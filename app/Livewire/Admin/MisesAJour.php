<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AutorisePermissions;
use App\Maj\DemandeMaj;
use App\Maj\SourceReleases;
use App\Maj\StatutMaj;
use App\Maj\VerificateurSignature;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

/**
 * Écran « Mises à jour » (auto-hébergé seulement, rôle global avec `admin.updates`). Il **demande** : la
 * commande planifiée `kintai:maj:appliquer` applique, hors de la requête web (jamais d'échange de code ici).
 * Chaque action revérifie droits et mode ; la détection (appel externe) est limitée à 5 par minute et par
 * utilisateur. Aucun identifiant ni adresse venant du client : la demande ne porte que ce que la source a annoncé.
 */
class MisesAJour extends Component
{
    use AutorisePermissions;

    public string $message = '';

    public bool $erreur = false;

    public function mount(): void
    {
        $this->verifierAcces();
    }

    public function verifier(SourceReleases $source, DemandeMaj $demande): void
    {
        $this->verifierAcces();

        if (! $this->autoriserAppelExterne()) {
            return;
        }

        if ($source->urlApi() === null) {
            $this->annoncer('maj.message_pas_de_source', true);

            return;
        }

        $release = $source->disponible();
        $demande->enregistrerDetection($release);

        $this->annoncer($release === null ? 'maj.message_a_jour' : 'maj.message_disponible', false);
    }

    public function demander(DemandeMaj $demande, StatutMaj $statut, VerificateurSignature $signature): void
    {
        $this->verifierAcces();

        $release = $demande->disponible();
        $etat = $statut->lire();

        if (! $signature->disponible()) {
            $this->annoncer('maj.message_cle_absente', true);
        } elseif ($release === null) {
            $this->annoncer('maj.message_rien_a_installer', true);
        } elseif (($etat['etat'] ?? '') === StatutMaj::EN_COURS || $demande->demande() !== null) {
            $this->annoncer('maj.message_deja_demandee', true);
        } else {
            $demande->demander($release, $this->utilisateur()->getKey());
            $this->annoncer('maj.message_demandee', false);
        }
    }

    public function annuler(DemandeMaj $demande): void
    {
        $this->verifierAcces();

        $demande->annuler();
        $this->annoncer('maj.message_annulee', false);
    }

    public function render(DemandeMaj $demande, StatutMaj $statut, VerificateurSignature $signature): View
    {
        $this->verifierAcces();

        return view('livewire.admin.mises-a-jour', [
            'installee' => (string) config('kintai.version'),
            'disponible' => $demande->disponible(),
            'verifieeLe' => $demande->verifieeLe(),
            'demande' => $demande->demande(),
            'statut' => $statut->lire(),
            'cleEmbarquee' => $signature->disponible(),
            'source' => (new SourceReleases)->urlApi(),
        ])->layout('layouts.app', ['titre' => __('maj.title')]);
    }

    /** Auto-hébergé, rôle global avec `admin.updates`. */
    private function verifierAcces(): void
    {
        abort_unless(config('kintai.mode') === 'selfhosted', 404);
        $this->autoriser('admin.updates');
    }

    private function autoriserAppelExterne(): bool
    {
        $cle = 'maj-appel:'.$this->utilisateur()->getKey();

        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->annoncer('maj.message_trop_de_requetes', true);

            return false;
        }

        RateLimiter::hit($cle, 60);

        return true;
    }

    private function annoncer(string $cle, bool $erreur): void
    {
        $this->message = __($cle);
        $this->erreur = $erreur;
    }
}
