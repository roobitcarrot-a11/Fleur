<?php

declare(strict_types=1);

class OrderModel
{
    public function __construct(protected PDO $pdo, protected string $jsonOrdersPath)
    {
        $this->productModel = new ProductModel($pdo);
    }
    private ProductModel $productModel;

    //=== Adapte au webService ===
    public const STATUTS = ['en attente', 'en cours', 'livré', 'annulé'];
    public const MODES_PAIEMENT = ['mobile_money', 'cash'];
    /** @return list<array<string, mixed>> */
    public static function lister(PDO $pdo): array
    {
        return self::depuis($pdo)->loadOrders();
    }

    public static function trouver(PDO $pdo, int $id): ?array
    {
        foreach (self::depuis($pdo)->loadOrders() as $order) {
            if ((int) ($order['database_id'] ?? 0) === $id) {
                return $order;
            }
        }

        return null;
    }

    private static function depuis(PDO $pdo): self
    {
        $config = Flight::get('config');

        return new self($pdo, $config['paths']['orders'] ?? 'orders.json');
    }

    /*  Fonction valider */
    public static function valider(array $data, bool $creation = true): array
    {
        $erreurs = [];

        if ($creation) {
            $clientId = filter_var($data['client_id'] ?? null, FILTER_VALIDATE_INT);
            if ($clientId === false || $clientId < 1) {
                $erreurs['client_id'] = 'entier positif attendu';
            }

            if (!in_array($data['mode_paiement'] ?? null, self::MODES_PAIEMENT, true)) {
                $erreurs['mode_paiement'] = 'valeur attendue : ' . implode(' ou ', self::MODES_PAIEMENT);
            }

            $referencePaiement = $data['reference_paiement'] ?? null;
            if ($referencePaiement !== null && (!is_string($referencePaiement) || strlen($referencePaiement) > 100)) {
                $erreurs['reference_paiement'] = 'texte de 100 caractères maximum attendu';
            }

            if (!array_key_exists('articles', $data)) {
                $erreurs['articles'] = 'obligatoire';
            }
        } else {
            if (!array_key_exists('statut', $data) && !array_key_exists('livreur', $data) && !array_key_exists('articles', $data)) {
                $erreurs['corps'] = 'envoyez statut, livreur et/ou articles';
            }
            if (array_key_exists('statut', $data) && !in_array($data['statut'], self::STATUTS, true)) {
                $erreurs['statut'] = 'valeur attendue : ' . implode(', ', self::STATUTS);
            }
            if (array_key_exists('livreur', $data) && $data['livreur'] !== null && !is_string($data['livreur'])) {
                $erreurs['livreur'] = 'texte ou null attendu';
            }
        }

        if (array_key_exists('articles', $data)) {
            if (!is_array($data['articles']) || $data['articles'] === []) {
                $erreurs['articles'] = 'liste non vide attendue';
            } else {
                foreach ($data['articles'] as $i => $ligne) {
                    $produitId = is_array($ligne) ? filter_var($ligne['produit_id'] ?? null, FILTER_VALIDATE_INT) : false;
                    $quantite = is_array($ligne) ? filter_var($ligne['quantite'] ?? null, FILTER_VALIDATE_INT) : false;
                    if ($produitId === false || $produitId < 1) {
                        $erreurs["articles[$i].produit_id"] = 'entier positif attendu';
                    }
                    if ($quantite === false || $quantite < 1 || $quantite > 99) {
                        $erreurs["articles[$i].quantite"] = 'entier entre 1 et 99 attendu';
                    }
                }
            }
        }

        return $erreurs;
    }
    // ======================================================================-
    public function create(int $clientId, string $paymentMethod, ?string $paymentReference, array $articles, float $total, ?int $actorUserId = null): string
    {
        $clientStatement = $this->pdo->prepare(
            'SELECT c.id_client, u.adresse_livraison
             FROM client AS c
             INNER JOIN utilisateur AS u ON u.id_utilisateur = c.id_utilisateur
             WHERE c.id_utilisateur = :id'
        );
        $clientStatement->execute(['id' => $clientId]);
        $client = $clientStatement->fetch();
        if ($client === false) {
            throw new RuntimeException('Le compte client est introuvable.');
        }

        $reference = 'CMD-' . strtoupper(bin2hex(random_bytes(5)));
        $this->pdo->beginTransaction();
        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO commande
                    (id_client, id_mode_paiement, id_statut, reference,
                     adresse_livraison, paiement_reference, montant_total)
                 VALUES
                    (:client, (SELECT id_mode_paiement FROM mode_paiement WHERE code = :mode),
                     (SELECT id_statut FROM statut_commande WHERE code = \'EN_ATTENTE\'),
                     :reference, :adresse, :paiement_reference, :total)'
            );
            $insert->execute([
                'client' => (int) $client['id_client'],
                'mode' => strtoupper($paymentMethod),
                'reference' => $reference,
                'adresse' => (string) $client['adresse_livraison'],
                'paiement_reference' => $paymentReference !== '' ? $paymentReference : null,
                'total' => $total,
            ]);
            $orderId = (int) $this->pdo->lastInsertId();
            $lineInsert = $this->pdo->prepare(
                'INSERT INTO commande_article
                    (id_commande, id_produit, nom_produit, prix_unitaire, quantite)
                 VALUES (:commande, :produit, :nom, :prix, :quantite)'
            );

            foreach ($articles as $article) {
                if (!$this->productModel->decrementStock((int) $article['produit_id'], (int) $article['quantite'], $actorUserId)) {
                    throw new DomainException('Stock insuffisant pour « ' . $article['nom'] . ' ».');
                }

                $lineInsert->execute([
                    'commande' => $orderId,
                    'produit' => $article['produit_id'],
                    'nom' => $article['nom'],
                    'prix' => $article['prix_unitaire'],
                    'quantite' => $article['quantite'],
                ]);
            }

            $historyInsert = $this->pdo->prepare(
                'INSERT INTO historique_statut_commande (id_commande, id_statut)
                 VALUES (:commande, (SELECT id_statut FROM statut_commande WHERE code = \'EN_ATTENTE\'))'
            );
            $historyInsert->execute(['commande' => $orderId]);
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
        foreach ($this->loadOrders() as $order) {
            if ((string) ($order['id'] ?? '') === $reference) {
                return $order;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function loadOrders(): array
    {
        $rows = $this->pdo->query(
            "SELECT co.id_commande AS database_id, co.reference AS id,
                    u.id_utilisateur AS client_id, u.nom AS client_nom, u.email AS client_email,
                    co.adresse_livraison, LOWER(mp.code) AS mode_paiement,
                    co.paiement_reference AS reference_paiement, co.montant_total AS total,
                    CASE sc.code WHEN 'EN_ATTENTE' THEN 'en attente'
                         WHEN 'EN_COURS' THEN 'en cours' WHEN 'LIVRE' THEN 'livré'
                         WHEN 'ANNULE' THEN 'annulé' ELSE LOWER(sc.code) END AS statut,
                    l.nom AS livreur, co.date_creation AS created_at
             FROM commande AS co
             INNER JOIN client AS c ON c.id_client = co.id_client
             INNER JOIN utilisateur AS u ON u.id_utilisateur = c.id_utilisateur
             INNER JOIN mode_paiement AS mp ON mp.id_mode_paiement = co.id_mode_paiement
             INNER JOIN statut_commande AS sc ON sc.id_statut = co.id_statut
             LEFT JOIN livreur AS l ON l.id_livreur = co.id_livreur
             ORDER BY co.date_creation DESC, co.id_commande DESC"
        )->fetchAll();

        $lines = $this->pdo->query(
            'SELECT co.reference, ca.id_produit AS produit_id, ca.nom_produit,
                    ca.prix_unitaire, ca.quantite
             FROM commande_article AS ca
             INNER JOIN commande AS co ON co.id_commande = ca.id_commande
             ORDER BY ca.id_commande_article'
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

    // public function listAll($roleFilter = null, $status = null, $search = null): array
    // {
    //     return $this->loadOrders();
    // }
    public function listAll(
        $roleFilter = null,
        ?string $status = null,
        $search = null,
        ?int $limit = null,
        int $offset = 0
    ): array {
        $orders = $this->loadOrders();

        if ($status !== null && trim($status) !== '') {
            $status = trim($status);
            $orders = array_values(array_filter(
                $orders,
                static fn(array $order): bool =>
                    ($order['statut'] ?? null) === $status
            ));
        }

        $offset = max(0, $offset);

        return $limit === null
            ? array_slice($orders, $offset)
            : array_slice($orders, $offset, max(0, $limit));
    }

    public function countAll(?string $status = null): int
    {
        $orders = $this->loadOrders();

        if ($status !== null && trim($status) !== '') {
            $status = trim($status);
            $orders = array_filter(
                $orders,
                static fn(array $order): bool =>
                    ($order['statut'] ?? null) === $status
            );
        }

        return count($orders);
    }

    public function countOverduePending(int $hours): int
    {
        $hours = max(1, $hours);
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM commande AS co
             INNER JOIN statut_commande AS sc ON sc.id_statut = co.id_statut
             WHERE sc.code = 'EN_ATTENTE'
               AND co.date_creation <= datetime('now', :age)"
        );
        $statement->execute(['age' => '-' . $hours . ' hours']);

        return (int) $statement->fetchColumn();
    }

    /** @return list<array{statut: string, date_changement: string, utilisateur: ?string}> */
    public function loadStatusHistory(string $reference): array
    {
        $statement = $this->pdo->prepare(
            'SELECT sc.libelle AS statut, h.date_changement, u.nom AS utilisateur
             FROM historique_statut_commande AS h
             INNER JOIN commande AS c ON c.id_commande = h.id_commande
             INNER JOIN statut_commande AS sc ON sc.id_statut = h.id_statut
             LEFT JOIN utilisateur AS u ON u.id_utilisateur = h.id_utilisateur
             WHERE c.reference = :reference
             ORDER BY h.date_changement ASC, h.id_historique ASC'
        );
        $statement->execute(['reference' => $reference]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
    /**
     * Annulation : les articles retournent en stock.
     * Sortie de l'état « annulé » : les articles sont à nouveau retirés du stock.
     * À appeler dans une transaction.
     */
    private function syncStock(int $orderId, string $oldCode, string $newCode, ?int $actorUserId): void
    {
        $cancelling = $newCode === 'ANNULE' && $oldCode !== 'ANNULE';
        $reviving = $oldCode === 'ANNULE' && $newCode !== 'ANNULE';
        if (!$cancelling && !$reviving) {
            return;
        }

        $statement = $this->pdo->prepare(
            'SELECT id_produit, nom_produit, quantite
         FROM commande_article
         WHERE id_commande = :id AND id_produit IS NOT NULL'
        );
        $statement->execute(['id' => $orderId]);

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $line) {
            $productId = (int) $line['id_produit'];
            $quantity = (int) $line['quantite'];
            if ($cancelling) {
                $this->productModel->restoreStock($productId, $quantity, $actorUserId);
            } elseif (!$this->productModel->decrementStock($productId, $quantity, $actorUserId)) {
                throw new DomainException(
                    'Stock insuffisant pour « ' . $line['nom_produit'] . ' » : impossible de réactiver cette commande.'
                );
            }
        }
    }

    public function updateStatus(string $orderId, string $status, ?string $courier, ?int $actorUserId = null): bool
    {
        $statusCode = match ($status) {
            'en attente' => 'EN_ATTENTE', 'en cours' => 'EN_COURS',
            'livré' => 'LIVRE', 'annulé' => 'ANNULE', default => null,
        };
        if ($statusCode === null) {
            return false;
        }

        $orderStatement = $this->pdo->prepare(
            'SELECT c.id_commande, sc.code AS status_code
         FROM commande AS c
         INNER JOIN statut_commande AS sc ON sc.id_statut = c.id_statut
         WHERE c.reference = :reference LIMIT 1'
        );
        $orderStatement->execute(['reference' => $orderId]);
        $currentOrder = $orderStatement->fetch(PDO::FETCH_ASSOC);
        if ($currentOrder === false) {
            $found = false;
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
            return $found;
        }

        $courierId = null;
        if ($courier !== null && $courier !== '') {
            $courierStatement = $this->pdo->prepare(
                'SELECT id_livreur FROM livreur WHERE nom = :nom AND actif = 1 LIMIT 1'
            );
            $courierStatement->execute(['nom' => $courier]);
            $courierId = $courierStatement->fetchColumn();
            if ($courierId === false) {
                return false;
            }
        }

        $this->pdo->beginTransaction();
        try {
            $update = $this->pdo->prepare(
                'UPDATE commande SET id_statut = (SELECT id_statut FROM statut_commande WHERE code = :status),
                                 id_livreur = :livreur WHERE id_commande = :id'
            );
            $update->execute([
                'status' => $statusCode,
                'livreur' => $courierId,
                'id' => (int) $currentOrder['id_commande'],
            ]);

            if ($currentOrder['status_code'] !== $statusCode) {
                $historyInsert = $this->pdo->prepare(
                    'INSERT INTO historique_statut_commande
                    (id_commande, id_statut, id_utilisateur)
                 VALUES (
                    :commande,
                    (SELECT id_statut FROM statut_commande WHERE code = :status),
                    :utilisateur
                 )'
                );
                $historyInsert->execute([
                    'commande' => (int) $currentOrder['id_commande'],
                    'status' => $statusCode,
                    'utilisateur' => $actorUserId,
                ]);

                // Seule ligne ajoutée : remise en stock / retrait selon le changement de statut
                $this->syncStock(
                    (int) $currentOrder['id_commande'],
                    (string) $currentOrder['status_code'],
                    $statusCode,
                    $actorUserId
                );
            }

            $updated = $update->rowCount() > 0;
            $this->pdo->commit();
            return $updated;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
    public function deleteByReference(string $reference): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT c.id_commande, sc.code AS status_code
         FROM commande AS c
         INNER JOIN statut_commande AS sc ON sc.id_statut = c.id_statut
         WHERE c.reference = :reference LIMIT 1'
        );
        $statement->execute(['reference' => $reference]);
        $order = $statement->fetch(PDO::FETCH_ASSOC);

        // Anciennes commandes du fichier JSON
        if ($order === false) {
            $found = false;
            JsonStore::updateList(
                $this->jsonOrdersPath,
                static function (array $orders) use ($reference, &$found): array {
                    $kept = [];
                    foreach ($orders as $item) {
                        if (($item['id'] ?? null) === $reference) {
                            $found = true;
                            continue;
                        }
                        $kept[] = $item;
                    }
                    return $kept;
                }
            );
            return $found;
        }

        $this->pdo->beginTransaction();
        try {
            // Une commande supprimée sans être annulée rend ses articles au stock
            $this->syncStock((int) $order['id_commande'], (string) $order['status_code'], 'ANNULE', null);

            $delete = $this->pdo->prepare('DELETE FROM commande WHERE id_commande = :id');
            $delete->execute(['id' => (int) $order['id_commande']]);
            $deleted = $delete->rowCount() > 0;
            $this->pdo->commit();
            return $deleted;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
