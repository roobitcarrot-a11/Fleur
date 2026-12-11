<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$separator = DIRECTORY_SEPARATOR;

return [
    'name' => 'Tiana Petals',
    'base_url' => rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/'),
    'mail_from' => (string) (getenv('MAIL_FROM') ?: 'no-reply@localhost'),
    'low_stock_threshold' => max(0, (int) (getenv('LOW_STOCK_THRESHOLD') !== false ? getenv('LOW_STOCK_THRESHOLD') : 5)),
    'order_overdue_hours' => max(1, (int) (getenv('ORDER_OVERDUE_HOURS') !== false ? getenv('ORDER_OVERDUE_HOURS') : 48)),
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
