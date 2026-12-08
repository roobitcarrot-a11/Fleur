<?php

declare(strict_types=1);

class OrderModel
{
    private const JSON_ORDERS_PATH = 'orders.json';

    public function __construct(protected PDO $pdo, protected string $jsonOrdersPath) {}

    public function create(int $clientId, string $paymentMethod, ?string $paymentReference, array $articles, float $total): string
    {
        $reference = 'CMD-' . strtoupper(bin2hex(random_bytes(5)));

        $this->pdo->beginTransaction();

        $statement = $this->pdo->prepare(
            'INSERT INTO commande
                 (reference, id_client, id_livreur, id_mode_paiement, id_statut,
                  adresse_livraison, paiement_reference, montant_total)
             VALUES
                 (:reference, :client_id, NULL, :mode_paiement, 1,
                  :adresse_livraison, :paiement_reference, :montant_total)'
        );

        $adresseStatement = $this->pdo->prepare(
            'SELECT adresse_livraison FROM utilisateurs WHERE id = :id LIMIT 1'
        );
        $adresseStatement->execute(['id' => $clientId]);
        $client = $adresseStatement->fetch();

        $adresse = $client ? (string) $client['adresse_livraison'] : '';

        try {
            $statement->execute([
                'reference' => $reference,
                'client_id' => $clientId,
                'mode_paiement' => $paymentMethod,
                'paiement_reference' => $paymentReference !== '' ? $paymentReference : null,
                'adresse_livraison' => $adresse,
                'montant_total' => $total,
            ]);
        } catch (\PDOException $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $orderId = $this->pdo->lastInsertId();

        // Insert order articles
        $articleStatement = $this->pdo->prepare(
            'INSERT INTO commande_article
                 (id_commande, id_produit, nom_produit, prix_unitaire, quantite)
             VALUES
                 (:id_commande, :id_produit, :nom_produit, :prix_unitaire, :quantite)'
        );

        foreach ($articles as $article) {
            $articleStatement->execute([
                'id_commande' => $orderId,
                'id_produit' => $article['produit_id'],
                'nom_produit' => $article['nom'],
                'prix_unitaire' => $article['prix_unitaire'],
                'quantite' => $article['quantite'],
            ]);
        }

        $this->pdo->commit();

        return $reference;
    }

    public function findByReference(string $reference): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT co.id, co.reference, co.utilisateur_id AS client_id,
                    u.nom AS client_nom, u.email AS client_email, co.adresse_livraison,
                    co.paiement_mode AS mode_paiement, co.paiement_reference AS reference_paiement,
                    co.montant_total AS total, co.statut, l.nom AS livreur,
                    co.date_creation AS created_at
             FROM commande AS co
             INNER JOIN utilisateurs AS u ON u.id = co.utilisateur_id
             LEFT JOIN livreurs AS l ON l.id = co.livreur_id
             WHERE co.reference = :reference
             LIMIT 1'
        );
        $statement->execute(['reference' => $reference]);
        $order = $statement->fetch();

        if ($order === false) {
            return null;
        }

        // Load order articles
        $articleStatement = $this->pdo->prepare(
            'SELECT id_produit, nom_produit, prix_unitaire, quantite
             FROM commande_article
             WHERE id_commande = :id_commande
             ORDER BY id'
        );
        $articleStatement->execute(['id_commande' => (int) $order['id']]);
        $articles = $articleStatement->fetchAll(\PDO::FETCH_ASSOC);

        $articlesDetail = [];
        foreach ($articles as $article) {
            $product = $this->getProduct((int) $article['id_produit']);
            $articlesDetail[] = [
                'produit_id' => $article['id_produit'],
                'nom' => $article['nom_produit'],
                'prix_unitaire' => (float) $article['prix_unitaire'],
                'quantite' => (int) $article['quantite'],
                'prix_final' => $product !== null ? round((float) $product['prix_final'] ?? 0, 2) : 0.0,
            ];
        }

        return [
            'id' => (int) $order['id'],
            'reference' => (string) $order['reference'],
            'client_id' => (int) $order['client_id'],
            'client_nom' => (string) $order['client_nom'],
            'client_email' => (string) $order['client_email'],
            'adresse_livraison' => (string) $order['adresse_livraison'],
            'mode_paiement' => (string) $order['mode_paiement'],
            'reference_paiement' => $order['reference_paiement'] !== null ? (string) $order['reference_paiement'] : null,
            'total' => (float) $order['total'],
            'statut' => (string) $order['statut'],
            'livreur' => $order['livreur'] !== null ? (string) $order['livreur'] : null,
            'created_at' => (string) $order['created_at'],
            'articles' => $articlesDetail,
        ];
    }

    public function listAll($roleFilter = null, $status = null, $search = null): array
    {
        $conditions = [];
        $parameters = [];

        if ($roleFilter !== null) {
            $conditions[] = 'co.utilisateur_id IN (SELECT id FROM utilisateurs WHERE `role` = :role)';
            $parameters[':role'] = $roleFilter;
        }

        if ($status !== null && $status !== '') {
            $conditions[] = 'co.id_statut = :status';
            $parameters[':status'] = $status;
        }

        if ($search !== null && $search !== '') {
            $conditions[] = '(co.reference LIKE :search OR u.nom LIKE :search OR u.email LIKE :search)';
            $parameters[':search'] = '%' . $search . '%';
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $query = 'SELECT co.id, co.reference, co.utilisateur_id AS client_id,
                         u.nom AS client_nom, u.email AS client_email, co.adresse_livraison,
                         co.paiement_mode AS mode_paiement, co.paiement_reference AS reference_paiement,
                         co.montant_total AS total, co.statut, l.nom AS livreur,
                         co.date_creation AS created_at
                  FROM commande AS co
                  INNER JOIN utilisateurs AS u ON u.id = co.utilisateur_id
                  LEFT JOIN livreurs AS l ON l.id = co.livreur_id
                  ' . $where . '
                  ORDER BY co.date_creation DESC, co.id DESC';

        $stmt = $this->pdo->prepare($query);
        foreach ($parameters as $name => $value) {
            $stmt->bindValue($name, $value, PDO::PARAM_STR);
        }
        $stmt->execute();

        $orders = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $orders[] = [
                'id' => (int) $row['id'],
                'reference' => (string) $row['reference'],
                'client_id' => (int) $row['client_id'],
                'client_nom' => (string) $row['client_nom'],
                'client_email' => (string) $row['client_email'],
                'adresse_livraison' => (string) $row['adresse_livraison'],
                'mode_paiement' => (string) $row['mode_paiement'],
                'reference_paiement' => $row['reference_paiement'] !== null ? (string) $row['reference_paiement'] : null,
                'total' => (float) $row['total'],
                'statut' => (string) $row['statut'],
                'livreur' => $row['livreur'] !== null ? (string) $row['livreur'] : null,
                'created_at' => (string) $row['created_at'],
                'articles' => [],
            ];
        }

        return $orders;
    }

    public function updateStatus(string $reference, string $status, ?string $courierName): bool
    {
        $validStatuses = ['en attente', 'en cours', 'livré', 'annulé'];
        if (!in_array($status, $validStatuses, true)) {
            return false;
        }

        $this->pdo->beginTransaction();

        $updateStatement = $this->pdo->prepare(
            'UPDATE commande SET statut = :statut WHERE reference = :reference'
        );

        $courierId = null;
        if ($courierName !== '' && $courierName !== null) {
            $courierStatement = $this->pdo->prepare(
                'SELECT id FROM livreur WHERE nom = :nom AND actif = 1 LIMIT 1'
            );
            $courierStatement->execute(['nom' => $courierName]);
            $courierRow = $courierStatement->fetch();

            if ($courierRow !== false) {
                $courierId = (int) $courierRow['id'];
            }
        }

        $updateStatement->execute([
            'statut' => $status,
            'reference' => $reference,
        ]);

        if ($courierId !== null) {
            $updateStatement2 = $this->pdo->prepare(
                'UPDATE commande SET livreur_id = :livreur_id WHERE reference = :reference'
            );
            $updateStatement2->execute(['livreur_id' => $courierId, 'reference' => $reference]);
        }

        $this->pdo->commit();

        return true;
    }

    private function getProduct(int $productId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, nom, `type`, prix, promo, stock, image_path, description
             FROM produits
             WHERE id = :id AND actif = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $productId]);
        $product = $statement->fetch();

        return $product === false ? null : [
            'id' => (int) $product['id'],
            'nom' => (string) $product['nom'],
            'type' => (string) $product['type'],
            'prix' => (float) $product['prix'],
            'promo' => (int) $product['promo'],
            'prix_final' => round((float) $product['prix'] * (1 - (int) $product['promo'] / 100), 2),
            'stock' => (int) $product['stock'],
        ];
    }
}