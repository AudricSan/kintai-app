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
    /**
     * @param  array<array-key, mixed>  $env  variables d'environnement du processus (`getenv() + $_ENV + $_SERVER`) :
     *                                        une instance configurée par l'environnement (Docker, php-fpm) n'a ni `.env` ni verrou
     */
    public function __construct(private readonly string $base, private readonly array $env = []) {}

    public function installe(): bool
    {
        if (is_file($this->fichierVerrou())) {
            return true;
        }

        // Une APP_KEY dans l'environnement du processus l'emporte sur tout `.env` (dotenv est immuable) : l'instance existe déjà.
        $cle = $this->env['APP_KEY'] ?? '';

        if (is_string($cle) && trim($cle) !== '') {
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
