<?php
class CommandeControllerV1
{
    // ===== HELPER =====
    private static function pdo(): PDO
    {
        $pdo = $GLOBALS['tiana_petals_pdo'] ?? null;
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('La connexion PDO du projet n’est pas initialisée.');
        }

        return $pdo;
    }

    /** Accepte un id numérique (1) ou une référence (CMD-...) et retourne la référence. */
    private static function resoudre(string $id): string
    {
        if (!ctype_digit($id)) {
            return $id;
        }

        $statement = self::pdo()->prepare('SELECT reference FROM commande WHERE id_commande = :id');
        $statement->execute(['id' => (int) $id]);
        $reference = $statement->fetchColumn();

        // Id inconnu : on laisse la valeur telle quelle, le 404 sera renvoyé plus loin
        return is_string($reference) ? $reference : $id;
    }

    /** Lit le corps JSON, ou répond 400 et retourne null. */
    private static function lireCorps(): ?array
    {
        $data = json_decode(Flight::request()->getBody(), true);
        if (!is_array($data)) {
            Reponse::erreur('Corps JSON invalide', 400);
            return null;
        }

        return $data;
    }
    private static function orderModel(): OrderModel
    {
        $pdo = $GLOBALS['tiana_petals_pdo'] ?? null;
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('La connexion PDO du projet n’est pas initialisée.');
        }

        $projectRoot = dirname(__DIR__, 3);
        $ordersPath = $projectRoot . DIRECTORY_SEPARATOR . 'data'
            . DIRECTORY_SEPARATOR . 'commandes.json';

        return new OrderModel($pdo, $ordersPath);
    }

    public static function lister(): void
    {
        // Reponse::ok(self::orderModel()->listAll());

        Reponse::ok(array_map(
            [CommandePresenterV1::class, 'presenter'],
            self::orderModel()->listAll()
        ));
    }

    public static function lire(string $id): void
    {
        $id = self::resoudre($id);
        $commande = self::orderModel()->findByReference($id);
        if ($commande === null) {
            Reponse::erreur('Commande introuvable', 404);
            return;
        }

        // Reponse::ok($commande);

        Reponse::ok(CommandePresenterV1::presenter($commande));
    }

    // ==== PARTIE4 ====
    public static function creer(): void
    {
        $data = self::lireCorps();
        if ($data === null) {
            return;
        }
        $erreurs = OrderModel::valider($data);
        if ($erreurs !== []) {
            Reponse::erreur('Données invalides', 400, $erreurs);
            return;
        }

        $clientId = (int) $data['client_id'];
        $mode = $data['mode_paiement'];
        $referencePaiement = $data['reference_paiement'] ?? null;
        $lignes = $data['articles'];

        $client = (new UserModel(self::pdo()))->findById($clientId);
        if ($client === false || ($client['role'] ?? '') !== 'client' || $client['client_id'] === null) {
            Reponse::erreur('Client introuvable.', 400);
            return;
        }

        $produits = new ProductModel(self::pdo());
        $articles = [];
        $total = 0.0;
        foreach ($lignes as $ligne) {
            $produitId = (int) $ligne['produit_id'];
            $quantite = (int) $ligne['quantite'];
            $produit = $produits->findById($produitId);
            if ($produit === null) {
                Reponse::erreur("Le produit $produitId est introuvable.", 400);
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
            // Stock insuffisant
            Reponse::erreur($exception->getMessage(), 400);
            return;
        }

        Flight::response()->header('Location', "/api/v1/commandes/$reference");
        // Reponse::ok(self::orderModel()->findByReference($reference), 201);
        Reponse::ok(CommandePresenterV1::presenter(self::orderModel()->findByReference($reference)), 201);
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
            Reponse::erreur('Données invalides', 400, $erreurs);
            return;
        }

        $model = self::orderModel();
        $commande = $model->findByReference($id);
        if ($commande === null) {
            Reponse::erreur('Commande introuvable', 404);
            return;
        }

        // Ce qui n'est pas envoyé reste inchangé
        $statut = $data['statut'] ?? $commande['statut'];
        $livreur = array_key_exists('livreur', $data) ? $data['livreur'] : ($commande['livreur'] ?? null);
        if (
            (array_key_exists('statut', $data) || array_key_exists('livreur', $data))
            && !$model->updateStatus($id, $statut, $livreur === '' ? null : $livreur)
        ) {
            Reponse::erreur('Livreur inconnu ou inactif.', 400);
            return;
        }


        // Reponse::ok($model->findByReference($id));

        Reponse::ok(CommandePresenterV1::presenter($model->findByReference($id)));
    }

    public static function supprimer(string $id): void
    {
        $id = self::resoudre($id);
        if (!self::orderModel()->deleteByReference($id)) {
            Reponse::erreur('Commande introuvable', 404);
            return;
        }

        Reponse::vide();
    }
}
