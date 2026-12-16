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

    public static function vide(int $code = 204): void
    {
        Flight::response()->status($code);
    }
}
