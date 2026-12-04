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

    'version' => '0.0.1',

    /*
    |--------------------------------------------------------------------------
    | Licence (auto-hébergé)
    |--------------------------------------------------------------------------
    |
    | Parle au serveur de licences (LicenseManager). Sans `url`, ou en mode `saas`, la licence est sans
    | objet : aucun plafond. La clé publique (PEM en base64) vérifie le jeton RS256 du serveur ; la clé
    | produit (jeton Bearer) identifie ce produit auprès de lui. `gratuit` : plafonds sans licence valable
    | (null = illimité) ; `max_bundles` : nombre de bundles actifs simultanément, au choix ; `bundles` : liste blanche
    | facultative de slugs en plus de ce quota (vide ou `*` = tous les slugs, dans la limite de `max_bundles`).
    |
    */

    'licence' => [
        'url' => env('KINTAI_LICENCE_URL', ''),
        'cle_produit' => env('KINTAI_LICENCE_CLE_PRODUIT', ''),
        'cle_publique_b64' => env('KINTAI_LICENCE_CLE_PUBLIQUE_B64', ''),
        'produit' => env('KINTAI_LICENCE_PRODUIT', 'kintai'),
        'emetteur' => env('KINTAI_LICENCE_EMETTEUR', ''),
        'delai' => (int) env('KINTAI_LICENCE_DELAI', 8), // secondes
        'gratuit' => [
            'max_stores' => (int) env('KINTAI_LICENCE_GRATUIT_MAGASINS', 1),
            'max_employees' => (int) env('KINTAI_LICENCE_GRATUIT_UTILISATEURS', 15),
            'max_organizations' => 1,
            'max_bundles' => (int) env('KINTAI_LICENCE_GRATUIT_BUNDLES_MAX', 5),
            'bundles' => array_values(array_filter(array_map('trim', explode(',', (string) env('KINTAI_LICENCE_GRATUIT_BUNDLES', ''))))),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Mises à jour (auto-hébergé)
    |--------------------------------------------------------------------------
    |
    | Source : releases GitHub (`depot` = « propriétaire/dépôt »), ou `url` (https, même forme de réponse).
    | Chaque release publie `Kintai-{version}.zip` et `Kintai-{version}.zip.sig` (signature Ed25519, clé publique
    | embarquée dans App\Maj\ClePublique). `automatique` : applique sans demande de l'administrateur.
    | `mysqldump` / `mysql` : binaires de sauvegarde et de restauration (SQLite : copie de fichiers).
    | `conserver` : nombre de sauvegardes (code + bases) gardées après une mise à jour réussie.
    |
    */

    'maj' => [
        'depot' => env('KINTAI_MAJ_DEPOT', ''),
        'url' => env('KINTAI_MAJ_URL', ''),
        'prereleases' => (bool) env('KINTAI_MAJ_PRERELEASES', false),
        'automatique' => (bool) env('KINTAI_MAJ_AUTO', false),
        'delai' => (int) env('KINTAI_MAJ_DELAI', 15), // secondes (détection)
        'delai_telechargement' => (int) env('KINTAI_MAJ_DELAI_TELECHARGEMENT', 300), // secondes
        'mysqldump' => env('KINTAI_MAJ_MYSQLDUMP', 'mysqldump'),
        'mysql' => env('KINTAI_MAJ_MYSQL', 'mysql'),
        'conserver' => (int) env('KINTAI_MAJ_CONSERVER', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | API REST
    |--------------------------------------------------------------------------
    |
    | `limite_par_minute` : requêtes par minute et par jeton (par organisation).
    |
    */

    'api' => [
        'limite_par_minute' => (int) env('KINTAI_API_LIMITE', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sauvegardes et tâches planifiées externes
    |--------------------------------------------------------------------------
    |
    | `dossier` : chemin ABSOLU des archives (jamais le disque `local`, déraciné par organisation) ; `conserver` :
    | nombre d'archives gardées. `cron.token` : jeton Bearer de l'endpoint `POST /api/cron/sauvegarde` pour un
    | ordonnanceur externe ; sans valeur, l'endpoint n'existe pas (404). Le jeton se règle dans le .env de l'installation.
    |
    */

    'sauvegardes' => [
        'dossier' => env('KINTAI_SAUVEGARDES_DOSSIER', storage_path('app/backups')),
        'conserver' => (int) env('KINTAI_SAUVEGARDES_CONSERVER', 7),
    ],

    /*
    |--------------------------------------------------------------------------
    | Devise des coûts de shift
    |--------------------------------------------------------------------------
    |
    | Code affiché après les montants (KINTAI_DEVISE). Les montants sont des entiers, sans décimales : prévu pour
    | le yen (défaut) et les devises sans centimes.
    |
    */

    'devise' => (string) env('KINTAI_DEVISE', 'JPY'),

    'cron' => [
        'token' => (string) env('KINTAI_CRON_TOKEN', ''),
    ],

    // Journal d'activité : les lignes plus anciennes sont purgées chaque nuit (kintai:activite:purger) ; 0 conserve tout.
    'activite' => [
        'retention_jours' => (int) env('KINTAI_ACTIVITE_RETENTION_JOURS', 365),
    ],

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
