<?php

declare(strict_types=1);

class OrderModel
{
    public function __construct(protected PDO $pdo, protected string $jsonOrdersPath) {}

    public function create(int $clientId, string $paymentMethod, ?string $paymentReference, array $articles, float $total): string
    {
        $reference = 'CMD-' . strtoupper(bin2hex(random_bytes(5)));

        $adresseStatement = $this->pdo->prepare(
            'SELECT adresse_livraison FROM utilisateurs WHERE id = :id LIMIT 1'
        );
        $adresseStatement->execute(['id' => $clientId]);
        $client = $adresseStatement->fetch();
        $adresse = $client ? (string) $client['adresse_livraison'] : '';

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO commandes
                     (reference, utilisateur_id, livreur_id, adresse_livraison, paiement_mode, paiement_reference, montant_total, statut)
                 VALUES
                     (:reference, :utilisateur_id, NULL, :adresse_livraison, :paiement_mode, :paiement_reference, :montant_total, :statut)'
            );
            $statement->execute([
                'reference' => $reference,
                'utilisateur_id' => $clientId,
                'adresse_livraison' => $adresse,
                'paiement_mode' => $paymentMethod,
                'paiement_reference' => $paymentReference !== '' ? $paymentReference : null,
                'montant_total' => $total,
                'statut' => 'en attente',
            ]);

            $orderId = (int) $this->pdo->lastInsertId();
            $articleStatement = $this->pdo->prepare(
                'INSERT INTO commande_articles
                     (commande_id, produit_id, nom_produit, prix_unitaire, quantite)
                 VALUES
                     (:commande_id, :produit_id, :nom_produit, :prix_unitaire, :quantite)'
            );

            foreach ($articles as $article) {
                $articleStatement->execute([
                    'commande_id' => $orderId,
                    'produit_id' => $article['produit_id'],
                    'nom_produit' => $article['nom'],
                    'prix_unitaire' => $article['prix_unitaire'],
                    'quantite' => $article['quantite'],
                ]);
            }

            $this->pdo->commit();
        } catch (\PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $reference;
    }

    public function findByReference(string $reference): ?array
    {
        foreach ($this->loadOrders() as $order) {
            if ((string) ($order['id'] ?? '') === $reference) {
                return $order;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function loadOrders(): array
    {
        $rows = $this->pdo->query(
            'SELECT co.id AS database_id, co.`reference` AS id, co.utilisateur_id AS client_id,
                    u.nom AS client_nom, u.email AS client_email, co.adresse_livraison,
                    co.paiement_mode AS mode_paiement,
                    co.paiement_reference AS reference_paiement,
                    co.montant_total AS total, co.statut, l.nom AS livreur,
                    co.date_creation AS created_at
             FROM commandes AS co
             INNER JOIN utilisateurs AS u ON u.id = co.utilisateur_id
             LEFT JOIN livreurs AS l ON l.id = co.livreur_id
             ORDER BY co.date_creation DESC, co.id DESC'
        )->fetchAll();
        $lines = $this->pdo->query(
            'SELECT co.`reference` AS reference, ca.produit_id, ca.nom_produit,
                    ca.prix_unitaire, ca.quantite
             FROM commande_articles AS ca
             INNER JOIN commandes AS co ON co.id = ca.commande_id
             ORDER BY ca.id'
        )->fetchAll();
        $linesByOrder = [];
        foreach ($lines as $line) {
            $unitPrice = (float) $line['prix_unitaire'];
            $quantity = (int) $line['quantite'];
            $linesByOrder[(string) $line['reference']][] = [
                'produit_id' => $line['produit_id'] === null ? null : (int) $line['produit_id'],
                'nom' => (string) $line['nom_produit'],
                'quantite' => $quantity,
                'prix_unitaire' => $unitPrice,
                'sous_total' => round($unitPrice * $quantity, 2),
            ];
        }

        $ordersByReference = [];
        foreach ($rows as $order) {
            $reference = (string) $order['id'];
            $order['database_id'] = (int) $order['database_id'];
            $order['client_id'] = (int) $order['client_id'];
            $order['total'] = (float) $order['total'];
            $order['articles'] = $linesByOrder[$reference] ?? [];
            $ordersByReference[$reference] = $order;
        }
        foreach (JsonStore::readList($this->jsonOrdersPath) as $order) {
            $reference = (string) ($order['id'] ?? '');
            if ($reference !== '' && !isset($ordersByReference[$reference])) {
                $ordersByReference[$reference] = $order;
            }
        }

        return array_values($ordersByReference);
    }

    public function listAll($roleFilter = null, $status = null, $search = null): array
    {
        // roleFilter/status/search are handled by controller for now to preserve behavior
        return $this->loadOrders();
    }

    public function updateStatus(string $orderId, string $status, ?string $courier): bool
    {
        $databaseOrder = $this->pdo->prepare(
            'SELECT id FROM commandes WHERE `reference` = :reference LIMIT 1'
        );
        $databaseOrder->execute(['reference' => $orderId]);
        $databaseOrderId = $databaseOrder->fetchColumn();
        $found = false;

        if ($databaseOrderId !== false) {
            $courierId = null;
            if ($courier !== null && $courier !== '') {
                $courierStatement = $this->pdo->prepare(
                    'SELECT id FROM livreurs WHERE nom = :nom AND actif = 1 LIMIT 1'
                );
                $courierStatement->execute(['nom' => $courier]);
                $courierId = $courierStatement->fetchColumn();
                if ($courierId === false) {
                    return false;
                }
            }

            $update = $this->pdo->prepare(
                'UPDATE commandes
                 SET statut = :statut, livreur_id = :livreur_id
                 WHERE id = :id'
            );
            $update->execute([
                'statut' => $status,
                'livreur_id' => $courierId,
                'id' => (int) $databaseOrderId,
            ]);
            $found = true;
        } else {
            JsonStore::updateList(
                $this->jsonOrdersPath,
                static function (array $orders) use ($orderId, $status, $courier, &$found): array {
                    foreach ($orders as &$order) {
                        if (($order['id'] ?? null) === $orderId) {
                            $order['statut'] = $status;
                            $order['livreur'] = $courier === '' ? null : $courier;
                            $found = true;
                            break;
                        }
                    }
                    unset($order);

                    return $orders;
                }
            );
        }

        return $found;
    }
}