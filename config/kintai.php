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

    /*
    |--------------------------------------------------------------------------
    | Proxys de confiance
    |--------------------------------------------------------------------------
    |
    | KINTAI_TRUSTED_PROXIES : liste d'IP ou de CIDR séparés par des virgules, ou `*`
    | (tout proxy, à réserver à un réseau fermé). Vide par défaut : aucun proxy de confiance,
    | donc request()->ip() est l'IP de la connexion et les en-têtes X-Forwarded-* sont ignorés.
    |
    */

    'trusted_proxies' => trim((string) env('KINTAI_TRUSTED_PROXIES', '')) === '*'
        ? '*'
        : array_values(array_filter(array_map('trim', explode(',', (string) env('KINTAI_TRUSTED_PROXIES', ''))))),

    /*
    |--------------------------------------------------------------------------
    | Limitation des connexions
    |--------------------------------------------------------------------------
    |
    | En plus du plafond par identifiant (Login::MAX_TENTATIVES), un plafond par organisation
    | et par IP, tous identifiants confondus, contre le « password spraying ».
    |
    */

    'auth' => [
        'ip_max_echecs' => (int) env('KINTAI_LOGIN_IP_MAX', 20),
        'ip_fenetre' => (int) env('KINTAI_LOGIN_IP_WINDOW', 900), // secondes
    ],

    /*
    |--------------------------------------------------------------------------
    | Version du noyau
    |--------------------------------------------------------------------------
    |
    | Comparée au `noyau_min` du manifeste de chaque bundle.
    |
    */

    'version' => '0.3.0',

    /*
    |--------------------------------------------------------------------------
    | Moteur de plugins (bundles)
    |--------------------------------------------------------------------------
    |
    | dossiers : un sous-dossier = un bundle (`<dossier>/<slug>/bundle.json`) ; KINTAI_BUNDLES_PATH
    |            accepte plusieurs chemins séparés par `;` ou `,`. Le premier reçoit les installations.
    | officiels / valides : listes blanches de slugs (KINTAI_PLUGINS_OFFICIELS, KINTAI_PLUGINS_VALIDES).
    |            En mode `saas`, seuls ces bundles sont chargés ; en auto-hébergé tout bundle présent l'est.
    |            Le champ `confiance` d'un `bundle.json` n'est jamais pris pour argent comptant.
    |
    */

    'plugins' => [
        // Un chemin relatif se lit depuis la racine de l'application (jamais depuis le dossier de travail du serveur).
        'dossiers' => array_values(array_map(
            fn (string $chemin): string => preg_match('#^([A-Za-z]:|[/\\\\])#', $chemin) === 1 ? $chemin : base_path($chemin),
            array_filter(array_map('trim', preg_split('/[;,]/', (string) env('KINTAI_BUNDLES_PATH', storage_path('bundles'))) ?: [])),
        )),
        'officiels' => array_values(array_filter(array_map('trim', explode(',', (string) env('KINTAI_PLUGINS_OFFICIELS', ''))))),
        'valides' => array_values(array_filter(array_map('trim', explode(',', (string) env('KINTAI_PLUGINS_VALIDES', ''))))),
    ],

];
