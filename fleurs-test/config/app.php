<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$separator = DIRECTORY_SEPARATOR;

return [
    'name' => 'Tiana Petals',
    'base_url' => rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/'),
    'mail_from' => (string) (getenv('MAIL_FROM') ?: 'no-reply@localhost'),
    'paths' => [
        'root' => $root,
        'controllers' => $root . $separator . 'app' . $separator . 'controllers',
        'services' => $root . $separator . 'app' . $separator . 'services',
        'views' => $root . $separator . 'app' . $separator . 'views',
        'data' => $root . $separator . 'data',
        'public' => $root . $separator . 'public',
        'product_uploads' => $root . $separator . 'public' . $separator . 'uploads' . $separator . 'produits',
        'products' => $root . $separator . 'data' . $separator . 'produits.json',
        'accounts' => $root . $separator . 'data' . $separator . 'comptes.json',
        'orders' => $root . $separator . 'data' . $separator . 'commandes.json',
    ],
];
