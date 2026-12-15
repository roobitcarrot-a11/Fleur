<?php
class CommandeControllerV1
{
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
}
