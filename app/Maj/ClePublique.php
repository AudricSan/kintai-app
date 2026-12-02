<?php

declare(strict_types=1);

namespace App\Maj;

/**
 * Clé publique Ed25519 des releases (32 octets en base64), embarquée dans le code livré.
 *
 * VIDE TANT QUE LE PROPRIÉTAIRE DU PRODUIT N'A PAS GÉNÉRÉ SA PAIRE (`php scripts/generate-release-keys.php`) :
 * la mise à jour refuse alors de tourner. La clé privée ne vit que dans le secret GitHub
 * `KINTAI_RELEASE_SIGNING_KEY` ; ne jamais la committer ici ni ailleurs.
 */
final class ClePublique
{
    public const BASE64 = 'dZLLs0x7NASRhBlPtYa/Vt9taNQ4BGAG4DdSnZLCBeg=';
}
