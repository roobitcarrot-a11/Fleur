<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$separator = DIRECTORY_SEPARATOR;

require $root . $separator . 'vendor' . $separator . 'autoload.php';

$config = require __DIR__ . $separator . 'app.php';
$pdo = require __DIR__ . $separator . 'database.php';

$cookieOptions = [
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
];
ini_set('session.use_strict_mode', '1');
session_set_cookie_params($cookieOptions);
session_start();

require_once $root . $separator . 'app' . $separator . 'controllers' . $separator . 'BaseController.php';
require_once $root . $separator . 'app' . $separator . 'services' . $separator . 'JsonStore.php';
require_once $root . $separator . 'app' . $separator . 'services' . $separator . 'Translator.php';
require_once $root . $separator . 'app' . $separator . 'models' . $separator . 'UserModel.php';
require_once $root . $separator . 'app' . $separator . 'models' . $separator . 'UserPreferenceModel.php';
require_once $root . $separator . 'app' . $separator . 'models' . $separator . 'ProductModel.php';
require_once $root . $separator . 'app' . $separator . 'models' . $separator . 'OrderModel.php';
require_once $root . $separator . 'app' . $separator . 'models' . $separator . 'CartModel.php';
require_once $root . $separator . 'app' . $separator . 'models' . $separator . 'AuditLogModel.php';
require_once $root . $separator . 'app' . $separator . 'models' . $separator . 'PasswordResetModel.php';
require_once $root . $separator . 'app' . $separator . 'models' . $separator . 'EmailVerificationModel.php';
require_once $root . $separator . 'app' . $separator . 'controllers' . $separator . 'CatalogueController.php';
require_once $root . $separator . 'app' . $separator . 'controllers' . $separator . 'ClientController.php';
require_once $root . $separator . 'app' . $separator . 'controllers' . $separator . 'AdminController.php';
require_once $root . $separator . 'app' . $separator . 'controllers' . $separator . 'ClientManagementController.php';
require_once $root . $separator . 'app' . $separator . 'controllers' . $separator . 'AdminAccessController.php';

require_once $root . $separator . 'app' . $separator . 'api' . $separator . 'v1' . $separator . 'CommandeControllerV1.php';
require_once $root . $separator . 'app' . $separator . 'api' . $separator . 'Reponse.php';

require_once $root . $separator . 'app' . $separator . 'api' . $separator . 'v1' . $separator . 'CommandePresenterV1.php';
require_once $root . $separator . 'app' . $separator . 'api' . $separator . 'v2' . $separator . 'CommandePresenterV2.php';
require_once $root . $separator . 'app' . $separator . 'api' . $separator . 'v2' . $separator . 'CommandeControllerV2.php';

require_once $root . $separator . 'app' . $separator . 'api' . $separator . 'DeprecationMiddleware.php';
Flight::set('pdo', $pdo);
Flight::set('config', $config);
Flight::view()->path = $config['paths']['views'];
Flight::view()->restrictToPath = true;
Flight::set('flight.debug', true);

$catalogueController = new CatalogueController($config, $pdo);
$clientController = new ClientController($config, $pdo);
$adminController = new AdminController($config, $pdo);
$clientManagementController = new ClientManagementController($config, $pdo);
$adminAccessController = new AdminAccessController($config, $pdo);

$registerRoutes = require __DIR__ . $separator . 'routes.php';
$registerRoutes(
    $catalogueController,
    $clientController,
    $adminController,
    $clientManagementController,
    $adminAccessController
);

