<?php

declare(strict_types=1);

return static function (
    CatalogueController $catalogueController,
    ClientController $clientController,
    AdminController $adminController,
    ClientManagementController $clientManagementController,
    AdminAccessController $adminAccessController
): void {
    Flight::route('GET /', [$catalogueController, 'index']);
    Flight::route('GET /produits/@id', [$catalogueController, 'show']);
    Flight::route('GET /connexion', [$clientController, 'loginForm']);
    Flight::route('POST /connexion', [$clientController, 'login']);
    Flight::route('GET /inscription', [$clientController, 'registerForm']);
    Flight::route('POST /inscription', [$clientController, 'register']);
    Flight::route('POST /deconnexion', [$clientController, 'logout']);
    Flight::route('GET /compte', [$clientController, 'account']);
    Flight::route('POST /compte', [$clientController, 'updateAccount']);
    Flight::route('GET /profil', [$clientController, 'profile']);
    Flight::route('POST /profil', [$clientController, 'updateProfile']);
    Flight::route('GET /panier', [$clientController, 'cart']);
    Flight::route('POST /panier/ajouter', [$clientController, 'addToCart']);
    Flight::route('POST /panier/modifier', [$clientController, 'updateCart']);
    Flight::route('POST /panier/supprimer', [$clientController, 'removeFromCart']);
    Flight::route('POST /commande/achat', [$clientController, 'buyNow']);
    Flight::route('GET /commande', [$clientController, 'checkout']);
    Flight::route('POST /commande', [$clientController, 'placeOrder']);
    Flight::route('GET /admin', [$adminController, 'dashboard']);
    Flight::route('GET /admin/commandes', [$adminController, 'orders']);
    Flight::route('GET /admin/commandes/nouveau', [$adminController, 'orderCreateForm']);
    Flight::route('GET /admin/produits', [$adminController, 'products']);
    Flight::route('GET /admin/commandes/@id', [$adminController, 'orderDetail']);
    Flight::route('POST /admin/commandes/nouveau', [$adminController, 'createOrder']);
    Flight::route('POST /admin/produits/ajouter', [$adminController, 'addProduct']);
    Flight::route('POST /admin/produits/modifier', [$adminController, 'updateProduct']);
    Flight::route('POST /admin/produits/supprimer', [$adminController, 'deleteProduct']);
    Flight::route('POST /admin/produits/supprimer-definitivement', [$adminController, 'hardDeleteProduct']);
    Flight::route('POST /admin/commandes/modifier', [$adminController, 'updateOrder']);
    Flight::route('GET /admin/clients', [$clientManagementController, 'index']);
    Flight::route('GET /admin/clients/nouveau', [$clientManagementController, 'createForm']);
    Flight::route('POST /admin/clients/nouveau', [$clientManagementController, 'create']);
    Flight::route('GET /admin/clients/@id/modifier', [$clientManagementController, 'editForm']);
    Flight::route('POST /admin/clients/modifier', [$clientManagementController, 'update']);
    Flight::route('POST /admin/clients/supprimer', [$clientManagementController, 'delete']);
    Flight::route('POST /admin/clients/supprimer-definitivement', [$clientManagementController, 'hardDelete']);
    Flight::route('GET /admin/clients/@id', [$clientManagementController, 'detail']);
    Flight::route('GET /admin/acces', [$adminAccessController, 'index']);
    Flight::route('POST /admin/acces/ajouter', [$adminAccessController, 'create']);
    Flight::route('POST /admin/acces/role', [$adminAccessController, 'updateRole']);
    Flight::route('GET /mot-de-passe-oublie', [$clientController, 'forgotPasswordForm']);
    Flight::route('POST /mot-de-passe-oublie', [$clientController, 'sendResetLink']);
    Flight::route('GET /reinitialiser-mot-de-passe', [$clientController, 'resetPasswordForm']);
    Flight::route('POST /reinitialiser-mot-de-passe', [$clientController, 'resetPassword']);
    Flight::route('GET /verifier-email', [$clientController, 'verifyEmail']);
    Flight::route('POST /renvoyer-verification', [$clientController, 'resendVerification']);
    Flight::route('GET /admin/journal', [$adminController, 'auditLogs']);
};
