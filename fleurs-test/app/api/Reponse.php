<?php
class Reponse
{
    public static function ok($data, int $code = 200): void
    {
        Flight::json($data, $code);
    }

    public static function erreur(string $message, int $code, array $details = []): void
    {
        $corps = ['erreur' => $message];
        if ($details !== []) {
            $corps['details'] = $details;
        }

        Flight::json($corps, $code);
    }

    public static function erreurV2(string $code, string $message, int $http, array $champs = []): void
    {
        $erreur = ['code' => $code, 'message' => $message];
        if ($champs !== []) {
            $erreur['champs'] = $champs;
        }
        Flight::json(['erreur' => $erreur], $http);
    }

    public static function vide(int $code = 204): void
    {
        Flight::response()->status($code);
    }
}
