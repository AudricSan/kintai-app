<?php

declare(strict_types=1);

/**
 * Génère une paire de clés Ed25519 pour signer les releases. N'ÉCRIT RIEN : les deux valeurs sont affichées.
 *
 *   php scripts/generate-release-keys.php
 *
 * - CLÉ PUBLIQUE : à coller dans App\Maj\ClePublique::BASE64 (puis publier une version qui la contient).
 * - CLÉ SECRÈTE : à enregistrer UNIQUEMENT dans le secret GitHub `KINTAI_RELEASE_SIGNING_KEY` (dépôt > Settings >
 *   Secrets and variables > Actions), puis à effacer du terminal. Ne jamais la committer ni la coller dans un fichier.
 */
// L'autoload charge au besoin le repli sodium_compat (PHP sans l'extension sodium).
require __DIR__.'/../vendor/autoload.php';

$paire = sodium_crypto_sign_keypair();

fwrite(STDOUT, "CLÉ PUBLIQUE (à embarquer dans App\\Maj\\ClePublique::BASE64) :\n");
fwrite(STDOUT, base64_encode(sodium_crypto_sign_publickey($paire))."\n\n");
fwrite(STDOUT, "CLÉ SECRÈTE (secret GitHub KINTAI_RELEASE_SIGNING_KEY, jamais dans un fichier) :\n");
fwrite(STDOUT, base64_encode(sodium_crypto_sign_secretkey($paire))."\n");
