<?php

declare(strict_types=1);

return static function (
    CatalogueController $catalogueController,
    ClientController $clientController,
    AdminController $adminController,
    ClientManagementController $clientManagementController,
    AdminAccessController $adminAccessController
): void {
    // ---------- CATALOGUE (public) ----------
    Flight::route('GET /', [$catalogueController, 'index']);

    Flight::group('/produits', static function () use ($catalogueController): void {
        Flight::route('GET /@id', [$catalogueController, 'show']);
    });

    // ---------- AUTHENTIFICATION ----------
    Flight::route('GET /connexion', [$clientController, 'loginForm']);
    Flight::route('POST /connexion', [$clientController, 'login']);
    Flight::route('GET /preferences', [$clientController, 'preferencesForm']);
    Flight::route('POST /preferences', [$clientController, 'savePreferences']);
    Flight::route('GET /mot-de-passe-oublie', [$clientController, 'forgotPasswordForm']);
    Flight::route('POST /mot-de-passe-oublie', [$clientController, 'requestPasswordReset']);
    Flight::route('GET /reinitialiser-mot-de-passe', [$clientController, 'resetPasswordForm']);
    Flight::route('POST /reinitialiser-mot-de-passe', [$clientController, 'resetPassword']);
    Flight::route('GET /inscription', [$clientController, 'registerForm']);
    Flight::route('POST /inscription', [$clientController, 'register']);
    Flight::route('GET /verification-email', [$clientController, 'emailVerificationForm']);
    Flight::route('POST /verification-email/renvoyer', [$clientController, 'resendEmailVerification']);
    Flight::route('GET /verifier-email', [$clientController, 'verifyEmail']);
    Flight::route('POST /deconnexion', [$clientController, 'logout']);

    // ---------- ESPACE CLIENT ----------
    Flight::route('GET /compte', [$clientController, 'account']);
    Flight::route('POST /compte', [$clientController, 'updateAccount']);
    Flight::route('GET /profil', [$clientController, 'profile']);
    Flight::route('POST /profil', [$clientController, 'updateProfile']);
    Flight::route('POST /profil/email', [$clientController, 'requestEmailChange']);

    // Panier
    Flight::route('GET /panier', [$clientController, 'cart']);
    Flight::group('/panier', static function () use ($clientController): void {
        Flight::route('POST /ajouter', [$clientController, 'addToCart']);
        Flight::route('POST /modifier', [$clientController, 'updateCart']);
        Flight::route('POST /supprimer', [$clientController, 'removeFromCart']);
    });

    // Commande
    Flight::route('GET /commande', [$clientController, 'checkout']);
    Flight::route('POST /commande', [$clientController, 'placeOrder']);
    Flight::group('/commande', static function () use ($clientController): void {
        Flight::route('POST /achat', [$clientController, 'buyNow']);
    });

    // ---------- ADMINISTRATION ----------
    Flight::route('GET /admin', [$adminController, 'dashboard']);

    Flight::group('/admin', static function () use (
        $adminController,
        $clientManagementController,
        $adminAccessController
    ): void {
        // Commandes (les routes fixes doivent rester avant /@id)
        Flight::route('GET /commandes', [$adminController, 'orders']);
        Flight::group('/commandes', static function () use ($adminController): void {
            Flight::route('GET /nouveau', [$adminController, 'orderCreateForm']);
            Flight::route('GET /@id', [$adminController, 'orderDetail']);
            Flight::route('POST /nouveau', [$adminController, 'createOrder']);
            Flight::route('POST /modifier', [$adminController, 'updateOrder']);
        });

        Flight::route('GET /journal', [$adminController, 'auditLogs']);

        // Produits
        Flight::route('GET /produits', [$adminController, 'products']);
        Flight::route('GET /corbeille', [$adminController, 'productTrash']);
        Flight::group('/corbeille', static function () use ($adminController): void {
            Flight::route('POST /restaurer', [$adminController, 'restoreProduct']);
            Flight::route('POST /supprimer-definitivement', [$adminController, 'deleteProductPermanently']);
        });
        Flight::group('/produits', static function () use ($adminController): void {
            Flight::route('POST /ajouter', [$adminController, 'addProduct']);
            Flight::route('POST /modifier', [$adminController, 'updateProduct']);
            Flight::route('POST /supprimer', [$adminController, 'deleteProduct']);
        });

        // Clients (les routes fixes doivent rester avant /@id)
        Flight::route('GET /clients', [$clientManagementController, 'index']);
        Flight::group('/clients', static function () use ($clientManagementController): void {
            Flight::route('GET /nouveau', [$clientManagementController, 'createForm']);
            Flight::route('POST /nouveau', [$clientManagementController, 'create']);
            Flight::route('GET /@id/modifier', [$clientManagementController, 'editForm']);
            Flight::route('POST /modifier', [$clientManagementController, 'update']);
            Flight::route('POST /supprimer', [$clientManagementController, 'delete']);
            Flight::route('GET /@id', [$clientManagementController, 'detail']);
        });

        // Accès / rôles
        Flight::route('GET /acces', [$adminAccessController, 'index']);
        Flight::group('/acces', static function () use ($adminAccessController): void {
            Flight::route('POST /ajouter', [$adminAccessController, 'create']);
            Flight::route('POST /role', [$adminAccessController, 'updateRole']);
        });
    });
};
