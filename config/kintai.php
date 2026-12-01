<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mode de déploiement
    |--------------------------------------------------------------------------
    |
    | `selfhosted` : une seule organisation, créée à l'installation, qui sert
    | toutes les requêtes quel que soit le domaine (aucune config de domaine).
    | `saas` : une organisation par domaine, une base de données par organisation.
    |
    */

    'mode' => env('KINTAI_MODE', 'selfhosted'),

];
