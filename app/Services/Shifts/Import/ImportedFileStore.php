<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fichiers d'import en attente de confirmation : disque privé `local` (racine propre à l'organisation, voir
 * docs/dev.md « Fichiers »), durée de vie courte, purge à chaque envoi et à la confirmation.
 */
final class ImportedFileStore
{
    public const DIRECTORY = 'imports/shifts';

    public const LIFETIME_SECONDS = 3600;

    /** Enregistre le fichier et renvoie son chemin relatif au disque. */
    public function put(UploadedFile $file): string
    {
        $this->purgeExpired();

        $path = self::DIRECTORY.'/'.Str::random(40).'.xlsx';
        Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath()));

        return $path;
    }

    /** Chemin absolu d'un fichier encore valide, sinon null (chemin inattendu, absent ou expiré). */
    public function absolutePath(string $path): ?string
    {
        if (preg_match('#^'.preg_quote(self::DIRECTORY, '#').'/[A-Za-z0-9]{40}\.xlsx$#', $path) !== 1) {
            return null;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($path) || $disk->lastModified($path) < time() - self::LIFETIME_SECONDS) {
            $this->forget($path);

            return null;
        }

        return $disk->path($path);
    }

    public function forget(string $path): void
    {
        if (str_starts_with($path, self::DIRECTORY.'/')) {
            Storage::disk('local')->delete($path);
        }
    }

    public function purgeExpired(): void
    {
        $disk = Storage::disk('local');

        foreach ($disk->files(self::DIRECTORY) as $file) {
            if ($disk->lastModified($file) < time() - self::LIFETIME_SECONDS) {
                $disk->delete($file);
            }
        }
    }
}
