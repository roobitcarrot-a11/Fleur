<?php

declare(strict_types=1);

final class OrderModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(
        int $clientId,
        string $paymentMethod,
        ?string $paymentReference,
        array $articles
    ): string {
        if ($articles === []) {
            throw new InvalidArgumentException('Une commande doit contenir au moins un article.');
        }

        $reference = 'CMD-' . strtoupper(bin2hex(random_bytes(5)));
        $this->pdo->beginTransaction();

        try {
            $userStatement = $this->pdo->prepare(
                'SELECT adresse_livraison FROM utilisateurs
                 WHERE id = :id AND deleted_at IS NULL LIMIT 1'
            );
            $userStatement->execute(['id' => $clientId]);
            $address = $userStatement->fetchColumn();
            if ($address === false || trim((string) $address) === '') {
                throw new RuntimeException('Le compte client ou son adresse de livraison est indisponible.');
            }

            $total = 0.0;
            $lines = [];
            $productStatement = $this->pdo->prepare(
                'SELECT nom, prix, promo, stock FROM produits
                 WHERE id = :id AND actif = 1 AND deleted_at IS NULL LIMIT 1'
            );
            $stockStatement = $this->pdo->prepare(
                'UPDATE produits
                 SET stock = stock - :deduct, date_modification = CURRENT_TIMESTAMP
                 WHERE id = :id AND actif = 1 AND deleted_at IS NULL
                       AND stock >= :minimum_quantity'
            );
            foreach ($articles as $article) {
                $productId = filter_var($article['produit_id'] ?? null, FILTER_VALIDATE_INT);
                $quantity = filter_var($article['quantite'] ?? null, FILTER_VALIDATE_INT);
                if (
                    $productId === false || $productId < 1
                    || $quantity === false || $quantity < 1
                ) {
                    throw new InvalidArgumentException('Une ligne de commande est invalide.');
                }

                $productStatement->execute(['id' => (int) $productId]);
                $product = $productStatement->fetch();
                if ($product === false) {
                    throw new DomainException('Un produit n’est plus disponible. Actualisez le panier.');
                }
                if ((int) $product['stock'] < $quantity) {
                    throw new DomainException('Le stock disponible est insuffisant pour un produit de la commande.');
                }

                $stockStatement->execute([
                    'deduct' => (int) $quantity,
                    'id' => (int) $productId,
                    'minimum_quantity' => (int) $quantity,
                ]);
                if ($stockStatement->rowCount() !== 1) {
                    throw new DomainException('Le stock vient de changer. Actualisez le panier et réessayez.');
                }

                $unitPrice = round(
                    (float) $product['prix'] * (1 - (int) $product['promo'] / 100),
                    2
                );
                $total += $unitPrice * (int) $quantity;
                $lines[] = [
                    'produit_id' => (int) $productId,
                    'nom' => (string) $product['nom'],
                    'prix_unitaire' => $unitPrice,
                    'quantite' => (int) $quantity,
                ];
            }
            $total = round($total, 2);

            $statement = $this->pdo->prepare(
                'INSERT INTO commandes
                    (reference, utilisateur_id, adresse_livraison, paiement_mode,
                     paiement_reference, montant_total, statut)
                 VALUES
                    (:reference, :utilisateur_id, :adresse, :mode, :reference_paiement,
                     :total, \'en attente\')'
            );
            $statement->execute([
                'reference' => $reference,
                'utilisateur_id' => $clientId,
                'adresse' => (string) $address,
                'mode' => $paymentMethod,
                'reference_paiement' => $paymentReference !== '' ? $paymentReference : null,
                'total' => $total,
            ]);
            $orderId = (int) $this->pdo->lastInsertId();

            $lineStatement = $this->pdo->prepare(
                'INSERT INTO commande_articles
                    (commande_id, produit_id, nom_produit, prix_unitaire, quantite)
                 VALUES
                    (:commande_id, :produit_id, :nom, :prix, :quantite)'
            );
            foreach ($lines as $line) {
                $lineStatement->execute([
                    'commande_id' => $orderId,
                    'produit_id' => $line['produit_id'],
                    'nom' => $line['nom'],
                    'prix' => $line['prix_unitaire'],
                    'quantite' => $line['quantite'],
                ]);
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return $reference;
    }

    public function findByReference(string $reference): ?array
    {
        $orders = $this->loadOrders(null, null, 'date', 'desc');
        foreach ($orders as $order) {
            if ($order['id'] === $reference) {
                return $order;
            }
        }

        return null;
    }

    public function listForUser(int $userId): array
    {
        return $this->loadOrders(null, null, 'date', 'desc', $userId);
    }

    public function listAll(
        ?string $roleFilter = null,
        ?string $status = null,
        ?string $search = null,
        string $sort = 'date',
        string $direction = 'desc'
    ): array {
        return $this->loadOrders($status, $search, $sort, $direction, null, $roleFilter);
    }

    private function loadOrders(
        ?string $status,
        ?string $search,
        string $sort,
        string $direction,
        ?int $userId = null,
        ?string $roleFilter = null
    ): array {
        $conditions = ['co.deleted_at IS NULL'];
        $parameters = [];
        if ($status !== null && $status !== '') {
            $conditions[] = 'co.statut = :statut';
            $parameters['statut'] = $status;
        }
        if ($search !== null && $search !== '') {
            $conditions[] = '(
                co.reference LIKE :reference
                OR u.nom LIKE :nom
                OR u.email LIKE :email
                OR EXISTS (
                    SELECT 1 FROM commande_articles AS ca_search
                    WHERE ca_search.commande_id = co.id
                      AND ca_search.nom_produit LIKE :produit
                )
            )';
            $pattern = '%' . $search . '%';
            $parameters['reference'] = $pattern;
            $parameters['nom'] = $pattern;
            $parameters['email'] = $pattern;
            $parameters['produit'] = $pattern;
        }
        if ($userId !== null) {
            $conditions[] = 'co.utilisateur_id = :user_id';
            $parameters['user_id'] = $userId;
        }
        if ($roleFilter === 'client') {
            $conditions[] = 'u.role = \'client\'';
        }

        $sortColumns = [
            'date' => 'co.date_creation',
            'client' => 'u.nom',
            'montant' => 'co.montant_total',
            'statut' => 'co.statut',
        ];
        $sortColumn = $sortColumns[$sort] ?? $sortColumns['date'];
        $sortDirection = strtolower($direction) === 'asc' ? 'ASC' : 'DESC';
        $statement = $this->pdo->prepare(
            'SELECT co.id AS database_id, co.reference AS id,
                    co.utilisateur_id AS client_id, u.nom AS client_nom,
                    u.email AS client_email, co.adresse_livraison,
                    co.paiement_mode AS mode_paiement,
                    co.paiement_reference AS reference_paiement,
                    co.montant_total AS total, co.statut, l.nom AS livreur,
                    co.date_creation AS created_at,
                    ca.produit_id, ca.nom_produit, ca.prix_unitaire, ca.quantite
             FROM commandes AS co
             INNER JOIN utilisateurs AS u ON u.id = co.utilisateur_id
             LEFT JOIN livreurs AS l ON l.id = co.livreur_id AND l.deleted_at IS NULL
             LEFT JOIN commande_articles AS ca ON ca.commande_id = co.id
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY ' . $sortColumn . ' ' . $sortDirection . ', co.id DESC, ca.id'
        );
        $statement->execute($parameters);
        $orders = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $reference = (string) $row['id'];
            if (!isset($orders[$reference])) {
                $orders[$reference] = [
                    'database_id' => (int) $row['database_id'],
                    'id' => $reference,
                    'client_id' => (int) $row['client_id'],
                    'client_nom' => (string) $row['client_nom'],
                    'client_email' => (string) $row['client_email'],
                    'adresse_livraison' => (string) $row['adresse_livraison'],
                    'mode_paiement' => (string) $row['mode_paiement'],
                    'reference_paiement' => $row['reference_paiement'],
                    'total' => (float) $row['total'],
                    'statut' => (string) $row['statut'],
                    'livreur' => $row['livreur'],
                    'created_at' => (string) $row['created_at'],
                    'articles' => [],
                ];
            }
            if ($row['nom_produit'] !== null) {
                $unitPrice = (float) $row['prix_unitaire'];
                $quantity = (int) $row['quantite'];
                $orders[$reference]['articles'][] = [
                    'produit_id' => $row['produit_id'] === null ? null : (int) $row['produit_id'],
                    'nom' => (string) $row['nom_produit'],
                    'quantite' => $quantity,
                    'prix_unitaire' => $unitPrice,
                    'sous_total' => round($unitPrice * $quantity, 2),
                ];
            }
        }

        return array_values($orders);
    }

    public function updateStatus(string $orderId, string $status, ?string $courier): bool
    {
        $courierId = null;
        if ($courier !== null && $courier !== '') {
            $courierStatement = $this->pdo->prepare(
                'SELECT id FROM livreurs
                 WHERE nom = :nom AND actif = 1 AND deleted_at IS NULL
                 LIMIT 1'
            );
            $courierStatement->execute(['nom' => $courier]);
            $courierId = $courierStatement->fetchColumn();
            if ($courierId === false) {
                return false;
            }
        }

        $this->pdo->beginTransaction();
        try {
            $orderStatement = $this->pdo->prepare(
                'SELECT id, statut FROM commandes
                 WHERE reference = :reference AND deleted_at IS NULL LIMIT 1'
            );
            $orderStatement->execute(['reference' => $orderId]);
            $order = $orderStatement->fetch();
            if ($order === false) {
                $this->pdo->rollBack();
                return false;
            }
            if ($order['statut'] === 'annulé' && $status !== 'annulé') {
                $this->pdo->rollBack();
                return false;
            }

            if ($order['statut'] !== 'annulé' && $status === 'annulé') {
                $articlesStatement = $this->pdo->prepare(
                    'SELECT produit_id, quantite FROM commande_articles
                     WHERE commande_id = :commande_id AND produit_id IS NOT NULL'
                );
                $articlesStatement->execute(['commande_id' => (int) $order['id']]);
                $restock = $this->pdo->prepare(
                    'UPDATE produits SET stock = stock + :quantite,
                            date_modification = CURRENT_TIMESTAMP
                     WHERE id = :id AND deleted_at IS NULL'
                );
                foreach ($articlesStatement->fetchAll(PDO::FETCH_ASSOC) as $article) {
                    $restock->execute([
                        'quantite' => (int) $article['quantite'],
                        'id' => (int) $article['produit_id'],
                    ]);
                }
            }

            $update = $this->pdo->prepare(
                'UPDATE commandes
                 SET statut = :statut, livreur_id = :livreur_id,
                     date_modification = CURRENT_TIMESTAMP
                 WHERE id = :id AND deleted_at IS NULL'
            );
            $update->execute([
                'statut' => $status,
                'livreur_id' => $courierId,
                'id' => (int) $order['id'],
            ]);
            $this->pdo->commit();

            return $update->rowCount() > 0;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
