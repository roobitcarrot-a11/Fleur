<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$separator = DIRECTORY_SEPARATOR;

return [
    'name' => 'Tiana Petals',
    'paths' => [
        'root' => $root,
        'controllers' => $root . $separator . 'app' . $separator . 'controllers',
        'services' => $root . $separator . 'app' . $separator . 'services',
        'views' => $root . $separator . 'app' . $separator . 'views',
        'public' => $root . $separator . 'public',
        'product_uploads' => $root . $separator . 'public' . $separator . 'uploads' . $separator . 'produits',
    ],
];
