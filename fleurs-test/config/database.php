<?php

declare(strict_types=1);

$environmentFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
$environmentValues = [];

if (is_file($environmentFile)) {
    $parsedValues = parse_ini_file($environmentFile, false, INI_SCANNER_RAW);
    if ($parsedValues === false) {
        throw new RuntimeException('Le fichier local de configuration .env est invalide.');
    }
    $environmentValues = $parsedValues;
}

$getEnvironmentValue = static function (string $name, string $default) use ($environmentValues): string {
    $value = getenv($name);

    if ($value !== false && $value !== '') {
        return $value;
    }

    if (isset($_ENV[$name]) && (string) $_ENV[$name] !== '') {
        return (string) $_ENV[$name];
    }

    return isset($environmentValues[$name]) ? (string) $environmentValues[$name] : $default;
};

$pdo = $GLOBALS['tiana_petals_pdo'] ?? null;

if (!($pdo instanceof PDO)) {
    $host = $getEnvironmentValue('DB_HOST', '127.0.0.1');
    $port = (int) $getEnvironmentValue('DB_PORT', '3306');
    $database = $getEnvironmentValue('DB_NAME', 'tiana_petals');
    $username = $getEnvironmentValue('DB_USER', 'root');
    $password = $getEnvironmentValue('DB_PASSWORD', 'Itokiana');

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $database
    );

    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $GLOBALS['tiana_petals_pdo'] = $pdo;
}

return $pdo;
