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
        Reponse::ok(self::orderModel()->listAll());
    }

    public static function lire(string $id): void
    {
        $commande = self::orderModel()->findByReference($id);
        if ($commande === null) {
            Reponse::erreur('Commande introuvable', 404);
            return;
        }

        Reponse::ok($commande);
    }

    // ==== PARTIE4 ====
    public static function creer(): void
    {
        $data = self::lireCorps();
        if ($data === null) {
            return;
        }

        $clientId = filter_var($data['client_id'] ?? null, FILTER_VALIDATE_INT);
        $mode = $data['mode_paiement'] ?? null;
        $referencePaiement = $data['reference_paiement'] ?? null;
        $lignes = $data['articles'] ?? null;

        if (
            $clientId === false || $clientId < 1
            || !in_array($mode, ['mobile_money', 'cash'], true)
            || ($referencePaiement !== null && (!is_string($referencePaiement) || strlen($referencePaiement) > 100))
            || !is_array($lignes) || $lignes === []
        ) {
            Reponse::erreur('Champs invalides : client_id, mode_paiement et articles sont obligatoires.', 400);
            return;
        }

        $client = (new UserModel(self::pdo()))->findById($clientId);
        if ($client === false || ($client['role'] ?? '') !== 'client' || $client['client_id'] === null) {
            Reponse::erreur('Client introuvable.', 400);
            return;
        }

        $produits = new ProductModel(self::pdo());
        $articles = [];
        $total = 0.0;
        foreach ($lignes as $ligne) {
            $produitId = is_array($ligne) ? filter_var($ligne['produit_id'] ?? null, FILTER_VALIDATE_INT) : false;
            $quantite = is_array($ligne) ? filter_var($ligne['quantite'] ?? null, FILTER_VALIDATE_INT) : false;
            if ($produitId === false || $produitId < 1 || $quantite === false || $quantite < 1 || $quantite > 99) {
                Reponse::erreur('Chaque article doit avoir un produit_id et une quantite (1 à 99).', 400);
                return;
            }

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
        Reponse::ok(self::orderModel()->findByReference($reference), 201);
    }

    public static function modifier(string $id): void
    {
        $data = self::lireCorps();
        if ($data === null) {
            return;
        }

        $model = self::orderModel();
        $commande = $model->findByReference($id);
        if ($commande === null) {
            Reponse::erreur('Commande introuvable', 404);
            return;
        }

        $statut = $data['statut'] ?? null;
        // Sans clé "livreur" dans le corps, on garde le livreur actuel
        $livreur = array_key_exists('livreur', $data) ? $data['livreur'] : ($commande['livreur'] ?? null);
        if (
            !in_array($statut, ['en attente', 'en cours', 'livré', 'annulé'], true)
            || ($livreur !== null && !is_string($livreur))
        ) {
            Reponse::erreur('Champs invalides : statut (en attente, en cours, livré, annulé) et livreur (texte ou null).', 400);
            return;
        }

        try {
            $modifie = $model->updateStatus($id, $statut, $livreur === '' ? null : $livreur);
        } catch (DomainException $exception) {
            // Réactivation d'une commande annulée sans stock suffisant
            Reponse::erreur($exception->getMessage(), 400);
            return;
        }

        if (!$modifie) {
            Reponse::erreur('Livreur inconnu ou inactif.', 400);
            return;
        }

        Reponse::ok($model->findByReference($id));
    }

    public static function supprimer(string $id): void
    {
        if (!self::orderModel()->deleteByReference($id)) {
            Reponse::erreur('Commande introuvable', 404);
            return;
        }

        Reponse::vide();
    }
}
