<?php
Flight::group('/api/v1', function () {
    Flight::route('GET /commandes',      [CommandeControllerV1::class, 'lister']);
    Flight::route('GET /commandes/@id',  [CommandeControllerV1::class, 'lire']);
    Flight::route('POST /commandes',     [CommandeControllerV1::class, 'creer']);
    Flight::route('PUT /commandes/@id',  [CommandeControllerV1::class, 'modifier']);
    Flight::route('DELETE /commandes/@id',[CommandeControllerV1::class, 'supprimer']);

},[new DeprecationMiddleware()]);


Flight::map('notFound', function () {
    if (str_starts_with(Flight::request()->url, '/api')) {
        Reponse::erreur('Route introuvable', 404);
        return;
    }

    // Page 404 HTML : même rendu que celui de Flight par défaut
    Flight::response()
        ->status(404)
        ->write('<h1>404 Not Found</h1><h3>The page you have requested could not be found.</h3>');
});

Flight::group('/api/v2', function () {
    Flight::route('GET /commandes',         [CommandeControllerV2::class, 'lister']);
    Flight::route('GET /commandes/@id',     [CommandeControllerV2::class, 'lire']);
    Flight::route('POST /commandes',        [CommandeControllerV2::class, 'creer']);
    Flight::route('PUT /commandes/@id',     [CommandeControllerV2::class, 'modifier']);
    Flight::route('DELETE /commandes/@id',  [CommandeControllerV2::class, 'supprimer']);
});