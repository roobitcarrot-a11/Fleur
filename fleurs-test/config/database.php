<?php

declare(strict_types=1);

$databasePath = dirname(__DIR__)
    . DIRECTORY_SEPARATOR . 'database'
    . DIRECTORY_SEPARATOR . 'petal.db';
$databaseAlreadyExists = is_file($databasePath);
$databaseDirectory = dirname($databasePath);

if (!is_dir($databaseDirectory) || !is_writable($databaseDirectory)) {
    throw new RuntimeException(
        'Le dossier du projet doit être accessible en écriture pour SQLite.'
    );
}

$pdo = $GLOBALS['tiana_petals_pdo'] ?? null;

if (!($pdo instanceof PDO)) {
    $pdo = new PDO('sqlite:' . $databasePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');
    if (!$databaseAlreadyExists) {
        $schemaPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'Schema.sql';
        $schema = file_get_contents($schemaPath);
        if ($schema === false) {
            throw new RuntimeException('Le schéma SQLite est introuvable.');
        }
        $pdo->exec($schema);
    }

    if ((int) $pdo->query('PRAGMA foreign_keys')->fetchColumn() !== 1) {
        throw new RuntimeException('Les clés étrangères SQLite ne sont pas activées.');
    }

    $GLOBALS['tiana_petals_pdo'] = $pdo;
}

return $pdo;
