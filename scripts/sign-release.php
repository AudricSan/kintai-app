<?php

declare(strict_types=1);

/**
 * Signe une archive de release : écrit `<archive>.sig` (signature Ed25519 détachée en base64).
 *
 *   KINTAI_RELEASE_SIGNING_KEY=... php scripts/sign-release.php dist/kintai-1.2.0.zip 1.2.0
 *
 * La clé secrète vient de la variable d'environnement (secret GitHub dans le workflow) : elle n'est ni lue dans
 * un fichier, ni affichée. Si une clé publique est déjà embarquée (App\Maj\ClePublique), la clé fournie doit en être
 * la jumelle : on refuse de signer avec une clé que les installations ne reconnaîtraient pas.
 */

use App\Maj\ClePublique;
use App\Maj\Signataire;

require __DIR__.'/../vendor/autoload.php';

[, $archive, $version] = array_pad($argv, 3, '');
$secrete = (string) getenv('KINTAI_RELEASE_SIGNING_KEY');

if ($archive === '' || preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $version) !== 1) {
    fwrite(STDERR, "Usage : KINTAI_RELEASE_SIGNING_KEY=... php scripts/sign-release.php <archive.zip> <version>\n");
    exit(2);
}

if ($secrete === '') {
    fwrite(STDERR, "KINTAI_RELEASE_SIGNING_KEY est vide ou absente : rien n'est signé.\n");
    exit(1);
}

try {
    if (ClePublique::BASE64 !== '' && ! hash_equals(ClePublique::BASE64, Signataire::clePublique($secrete))) {
        fwrite(STDERR, "La clé secrète ne correspond pas à la clé publique embarquée (App\\Maj\\ClePublique) : rien n'est signé.\n");
        exit(1);
    }

    file_put_contents($archive.'.sig', Signataire::signer($archive, $version, $secrete)."\n");
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}

fwrite(STDOUT, "Signature écrite : {$archive}.sig\n");

if (ClePublique::BASE64 === '') {
    fwrite(STDERR, "ATTENTION : aucune clé publique n'est embarquée dans App\\Maj\\ClePublique : les installations refuseront cette release.\n");
}
