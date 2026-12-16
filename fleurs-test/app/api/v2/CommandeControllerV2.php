<?php
class CommandeControllerV2
{
    // ===== HELPERS (copiés de la v1 : les deux versions restent indépendantes) =====
    private static function pdo(): PDO
    {
        $pdo = $GLOBALS['tiana_petals_pdo'] ?? null;
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('La connexion PDO du projet n’est pas initialisée.');
        }

        return $pdo;
    }

    /** Accepte un id numérique (4) ou une référence (CMD-...) et retourne la référence. */
    private static function resoudre(string $id): string
    {
        if (!ctype_digit($id)) {
            return $id;
        }

        $statement = self::pdo()->prepare('SELECT reference FROM commande WHERE id_commande = :id');
        $statement->execute(['id' => (int) $id]);
        $reference = $statement->fetchColumn();

        return is_string($reference) ? $reference : $id;
    }

    private static function orderModel(): OrderModel
    {
        $projectRoot = dirname(__DIR__, 3);
        $ordersPath = $projectRoot . DIRECTORY_SEPARATOR . 'data'
            . DIRECTORY_SEPARATOR . 'commandes.json';

        return new OrderModel(self::pdo(), $ordersPath);
    }
    /** Lit le corps JSON, ou répond 400 et retourne null. */
    private static function lireCorps(): ?array
    {
        $data = json_decode(Flight::request()->getBody(), true);
        if (!is_array($data)) {
            Reponse::erreurV2('JSON_INVALIDE', 'Corps JSON invalide', 400);
            return null;
        }

        return $data;
    }

    // ===== LECTURE =====
    public static function lister(): void
    {
        $q = Flight::request()->query;
        $statut = (isset($q['statut']) && $q['statut'] !== '') ? (string) $q['statut'] : null;
        $page = filter_var($q['page'] ?? 1, FILTER_VALIDATE_INT);
        $limite = filter_var($q['limite'] ?? 10, FILTER_VALIDATE_INT);

        // Paramètres invalides : 400 avec le détail champ par champ
        $champs = [];
        if ($page === false || $page < 1) {
            $champs['page'] = 'entier >= 1 attendu';
        }
        if ($limite === false || $limite < 1 || $limite > 100) {
            $champs['limite'] = 'entier entre 1 et 100 attendu';
        }
        if ($statut !== null && !in_array($statut, OrderModel::STATUTS, true)) {
            $champs['statut'] = 'valeur attendue : ' . implode(', ', OrderModel::STATUTS);
        }
        if ($champs !== []) {
            Reponse::erreurV2('VALIDATION', 'Paramètres invalides', 400, $champs);
            return;
        }

        $model = self::orderModel();
        $liste = $model->listAll(null, $statut, null, $limite, ($page - 1) * $limite);

        Reponse::ok([
            'data' => array_map([CommandePresenterV2::class, 'presenter'], $liste),
            'meta' => [
                'page' => $page,
                'limite' => $limite,
                'total' => $model->countAll($statut),
            ],
        ]);
    }

    public static function lire(string $id): void
    {
        $commande = self::orderModel()->findByReference(self::resoudre($id));
        if ($commande === null) {
            Reponse::erreurV2('NOT_FOUND', 'Commande introuvable', 404);
            return;
        }

        Reponse::ok(['data' => CommandePresenterV2::presenter($commande)]);
    }

    // ===== ÉCRITURE =====
    public static function creer(): void
    {
        $data = self::lireCorps();
        if ($data === null) {
            return;
        }

        $erreurs = OrderModel::valider($data);
        if ($erreurs !== []) {
            Reponse::erreurV2('VALIDATION', 'Données invalides', 400, $erreurs);
            return;
        }

        $clientId = (int) $data['client_id'];
        $mode = $data['mode_paiement'];
        $referencePaiement = $data['reference_paiement'] ?? null;
        $lignes = $data['articles'];

        $client = (new UserModel(self::pdo()))->findById($clientId);
        if ($client === false || ($client['role'] ?? '') !== 'client' || $client['client_id'] === null) {
            Reponse::erreurV2('VALIDATION', 'Données invalides', 400, ['client_id' => 'client introuvable']);
            return;
        }

        $produits = new ProductModel(self::pdo());
        $articles = [];
        $total = 0.0;
        foreach ($lignes as $i => $ligne) {
            $produitId = (int) $ligne['produit_id'];
            $quantite = (int) $ligne['quantite'];
            $produit = $produits->findById($produitId);
            if ($produit === null) {
                Reponse::erreurV2('VALIDATION', 'Données invalides', 400, ["articles[$i].produit_id" => 'produit introuvable']);
                return;
            }

            $prix = (float) $produit['prix_final'];
            $sousTotal = round($prix * $quantite, 2);
            $total += $sousTotal;
            $articles[] = [
                'produit_id' => $produitId,
                'nom' => (string) $produit['nom'],
                'quantite' => $quantite,
                'prix_unitaire' => $prix,
                'sous_total' => $sousTotal,
            ];
        }

        try {
            $reference = self::orderModel()->create(
                (int) $client['id'],
                $mode,
                $referencePaiement,
                $articles,
                round($total, 2)
            );
        } catch (DomainException $exception) {
            Reponse::erreurV2('STOCK_INSUFFISANT', $exception->getMessage(), 400);
            return;
        }

        Flight::response()->header('Location', "/api/v2/commandes/$reference");
        Reponse::ok(['data' => CommandePresenterV2::presenter(self::orderModel()->findByReference($reference))], 201);
    }

    public static function modifier(string $id): void
    {
        $id = self::resoudre($id);

        $data = self::lireCorps();
        if ($data === null) {
            return;
        }

        $erreurs = OrderModel::valider($data, false);
        if ($erreurs !== []) {
            Reponse::erreurV2('VALIDATION', 'Données invalides', 400, $erreurs);
            return;
        }

        $model = self::orderModel();
        $commande = $model->findByReference($id);
        if ($commande === null) {
            Reponse::erreurV2('NOT_FOUND', 'Commande introuvable', 404);
            return;
        }

        // Ce qui n'est pas envoyé reste inchangé
        $statut = $data['statut'] ?? $commande['statut'];
        $livreur = array_key_exists('livreur', $data) ? $data['livreur'] : ($commande['livreur'] ?? null);
        if (array_key_exists('statut', $data) || array_key_exists('livreur', $data)) {
            try {
                $ok = $model->updateStatus($id, $statut, $livreur === '' ? null : $livreur);
            } catch (DomainException $exception) {
                Reponse::erreurV2('STOCK_INSUFFISANT', $exception->getMessage(), 400);
                return;
            }
            if (!$ok) {
                Reponse::erreurV2('VALIDATION', 'Données invalides', 400, ['livreur' => 'inconnu ou inactif']);
                return;
            }
        }

        Reponse::ok(['data' => CommandePresenterV2::presenter($model->findByReference($id))]);
    }

    public static function supprimer(string $id): void
    {
        $id = self::resoudre($id);
        if (!self::orderModel()->deleteByReference($id)) {
            Reponse::erreurV2('NOT_FOUND', 'Commande introuvable', 404);
            return;
        }

        Reponse::vide();
    }
}