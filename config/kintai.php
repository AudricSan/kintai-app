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

    /*
    |--------------------------------------------------------------------------
    | Langues de l'interface
    |--------------------------------------------------------------------------
    |
    | Code de langue => nom dans cette langue (affiché tel quel dans le sélecteur).
    | Chaque code doit avoir son fichier `lang/<code>.json` (vérifié par `composer check-lang`).
    |
    */

    'locales' => [
        'fr' => 'Français',
        'en' => 'English',
        'ja' => '日本語',
    ],

];
