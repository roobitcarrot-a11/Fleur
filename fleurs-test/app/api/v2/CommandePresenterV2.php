<?php
class CommandePresenterV2
{
    public static function presenter(array $c): array
    {
        return [
            'id'            => $c['id'],                        // référence CMD-...
            'client'        => $c['client_nom'] ?? null,
            'montant'       => ['valeur' => $c['total'] ?? 0, 'devise' => 'MGA'],
            'statut'        => $c['statut'] ?? null,
            'date_commande' => $c['created_at'] ?? null,
        ];
    }
}