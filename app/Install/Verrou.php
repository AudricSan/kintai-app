<?php

declare(strict_types=1);

namespace App\Install;

/**
 * Verrou de l'installateur : c'est LE point de sécurité, car `public/install.php` est livré avec chaque version (mises
 * à jour comprises) et ne doit jamais permettre de recréer une installation existante.
 *
 * Installé = fichier `storage/installed.lock`, OU un `.env` qui porte déjà une `APP_KEY` (les installations antérieures
 * à l'installateur n'ont pas de fichier de verrou). Seule exception : le drapeau `storage/install.pending`, posé quand
 * l'installateur écrit le `.env` et retiré à la fin, qui permet de reprendre une installation interrompue.
 */
final class Verrou
{
    public function __construct(private readonly string $base) {}

    public function installe(): bool
    {
        if (is_file($this->fichierVerrou())) {
            return true;
        }

        if (is_file($this->fichierEnCours())) {
            return false;
        }

        return $this->envAUneCle();
    }

    /** Pose le drapeau « installation en cours » juste avant d'écrire le `.env`. */
    public function demarrer(): void
    {
        $this->ecrire($this->fichierEnCours(), date('c'));
    }

    /** Verrouille définitivement et retire le drapeau. */
    public function terminer(): void
    {
        $this->ecrire($this->fichierVerrou(), date('c'));
        @unlink($this->fichierEnCours());
    }

    public function fichierVerrou(): string
    {
        return $this->base.'/storage/installed.lock';
    }

    public function fichierEnCours(): string
    {
        return $this->base.'/storage/install.pending';
    }

    private function envAUneCle(): bool
    {
        $env = $this->base.'/.env';

        if (! is_file($env)) {
            return false;
        }

        $contenu = (string) file_get_contents($env);

        return preg_match('/^\s*APP_KEY\s*=\s*\S+/m', $contenu) === 1;
    }

    private function ecrire(string $fichier, string $contenu): void
    {
        if (file_put_contents($fichier, $contenu) === false) {
            throw new \RuntimeException('Écriture impossible : '.basename($fichier));
        }
    }
}
