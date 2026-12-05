<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AutorisePermissions;
use App\Onboarding\ReglagesOperations;
use App\Sauvegardes\Sauvegardes;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use Throwable;

/**
 * Écran « Sauvegardes » (auto-hébergé seulement, rôle global avec `admin.backups`) : lancer une sauvegarde, voir et
 * télécharger les archives, en supprimer. 404 en SaaS : l'archive contient les données de toutes les organisations.
 * Chaque action revérifie droits et mode ; le nom d'une archive est filtré (jamais de chemin venu du client).
 */
class SauvegardesEcran extends Component
{
    use AutorisePermissions;

    private const PAR_MINUTE = 3;

    public string $message = '';

    public bool $erreur = false;

    public function mount(): void
    {
        $this->verifierAcces();
    }

    public function sauvegarder(Sauvegardes $sauvegardes): void
    {
        $this->verifierAcces();

        $cle = 'sauvegarde:'.$this->utilisateur()->getKey();

        if (RateLimiter::tooManyAttempts($cle, self::PAR_MINUTE)) {
            $this->annoncer('backups.message_too_many', true);

            return;
        }

        RateLimiter::hit($cle, 60);

        try {
            $sauvegardes->creer();
        } catch (Throwable $e) {
            report($e);
            $this->annoncer('backups.message_failed', true);

            return;
        }

        $this->annoncer('backups.message_created', false);
    }

    public function supprimer(Sauvegardes $sauvegardes, string $nom): void
    {
        $this->verifierAcces();

        $supprimee = $sauvegardes->supprimer($nom);
        $this->annoncer($supprimee ? 'backups.message_deleted' : 'backups.message_missing', ! $supprimee);
    }

    public function render(Sauvegardes $sauvegardes): View
    {
        $this->verifierAcces();
        ReglagesOperations::appliquer();

        return view('livewire.admin.sauvegardes', [
            'archives' => $sauvegardes->liste(),
            'conserver' => max(1, (int) config('kintai.sauvegardes.conserver')),
            'cron' => (string) config('kintai.cron.token') !== '',
        ])->layout('layouts.app', ['titre' => __('backups.title')]);
    }

    private function verifierAcces(): void
    {
        abort_unless(config('kintai.mode') === 'selfhosted', 404);
        $this->autoriser('admin.backups');
    }

    private function annoncer(string $cle, bool $erreur): void
    {
        $this->message = __($cle);
        $this->erreur = $erreur;
    }
}
