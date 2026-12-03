<?php

declare(strict_types=1);

namespace App\Maj;

/** Une release publiée : version, notes, et adresses de l'archive et de sa signature (convention d'assets : {@see self::nomArchive()}). */
final class Release
{
    public function __construct(
        public readonly string $version,
        public readonly string $tag,
        public readonly string $notes,
        public readonly string $urlArchive,
        public readonly string $urlSignature,
        public readonly bool $prerelease = false,
        public readonly ?string $publieeLe = null,
    ) {}

    /** Nom de l'archive d'une version : `Kintai-1.2.3.zip` (même convention dans le workflow de release). */
    public static function nomArchive(string $version): string
    {
        return "Kintai-{$version}.zip";
    }

    /** Nom de la signature : `Kintai-1.2.3.zip.sig` (Ed25519 en base64). */
    public static function nomSignature(string $version): string
    {
        return self::nomArchive($version).'.sig';
    }

    /** @return array<string, mixed> */
    public function versTableau(): array
    {
        return [
            'version' => $this->version,
            'tag' => $this->tag,
            'notes' => $this->notes,
            'url_archive' => $this->urlArchive,
            'url_signature' => $this->urlSignature,
            'prerelease' => $this->prerelease,
            'publiee_le' => $this->publieeLe,
        ];
    }

    /** @param  array<string, mixed>  $donnees */
    public static function depuisTableau(array $donnees): ?self
    {
        foreach (['version', 'tag', 'url_archive', 'url_signature'] as $cle) {
            if (! isset($donnees[$cle]) || ! is_string($donnees[$cle])) {
                return null;
            }
        }

        return new self(
            $donnees['version'],
            $donnees['tag'],
            is_string($donnees['notes'] ?? null) ? $donnees['notes'] : '',
            $donnees['url_archive'],
            $donnees['url_signature'],
            (bool) ($donnees['prerelease'] ?? false),
            is_string($donnees['publiee_le'] ?? null) ? $donnees['publiee_le'] : null,
        );
    }
}
