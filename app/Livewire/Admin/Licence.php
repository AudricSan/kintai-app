<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Licence\ActionsLicence;
use App\Licence\Licence as ServiceLicence;
use App\Licence\Quotas;
use App\Licence\ReponseLicence;
use App\Livewire\Concerns\AutorisePermissions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

/**
 * Écran « Licence » (auto-hébergé seulement, rôle global avec `admin.license`) : activer une clé, revalider,
 * oublier la licence, voir l'état et les plafonds. Chaque action revérifie droits et mode : un endpoint
 * Livewire ne rejoue pas les contrôles de la route. Les appels au serveur de licences sont limités par
 * utilisateur (5 par minute).
 */
class Licence extends Component
{
    use AutorisePermissions;

    private const TENTATIVES_PAR_MINUTE = 5;

    public string $cle = '';

    public string $message = '';

    public bool $erreur = false;

    public function mount(): void
    {
        $this->verifierAcces();
    }

    public function activer(ActionsLicence $actions): void
    {
        $this->verifierAcces();
        $this->validate(['cle' => ['required', 'string', 'max:64']]);

        if (! $this->autoriserAppelExterne()) {
            return;
        }

        $reponse = $actions->activer($this->cle);
        $this->cle = '';

        $this->annoncer($reponse, 'licence.message_activee');
    }

    public function verifier(ActionsLicence $actions): void
    {
        $this->verifierAcces();

        if (! $this->autoriserAppelExterne()) {
            return;
        }

        $reponse = $actions->verifier();

        if ($reponse === null) {
            $this->message = __('licence.message_aucune_cle');
            $this->erreur = true;

            return;
        }

        $this->annoncer($reponse, 'licence.message_verifiee');
    }

    public function oublier(ActionsLicence $actions): void
    {
        $this->verifierAcces();

        if (! $this->autoriserAppelExterne()) {
            return;
        }

        $actions->oublier();
        $this->message = __('licence.message_oubliee');
        $this->erreur = false;
    }

    public function render(ServiceLicence $licence, Quotas $quotas): View
    {
        $this->verifierAcces();

        $etat = $licence->etat();
        $accordes = $licence->bundlesAccordes();

        return view('livewire.admin.licence', [
            'etat' => $etat,
            'cleMasquee' => $this->masquer($licence->cle()),
            'quotas' => array_map(fn (string $ressource): array => [
                'ressource' => $ressource,
                'utilise' => $quotas->utilise($ressource),
                'limite' => $quotas->limite($ressource),
                'depasse' => $quotas->depasse($ressource),
            ], [Quotas::MAGASINS, Quotas::UTILISATEURS]),
            'bundlesAccordes' => $accordes,
            'bundlesActifs' => $quotas->bundlesActifs(),
            'bundlesLimite' => $quotas->limiteBundles(),
            'bundlesDepasses' => $quotas->bundlesDepasses(),
            'serveur' => (string) $licence->urlServeur(),
        ])->layout('layouts.app', ['titre' => __('licence.title')]);
    }

    /** Auto-hébergé, serveur de licences configuré, rôle global avec `admin.license`. */
    private function verifierAcces(): void
    {
        abort_unless(app(ServiceLicence::class)->active(), 404);
        $this->autoriser('admin.license');
    }

    private function autoriserAppelExterne(): bool
    {
        $cle = 'licence-appel:'.$this->utilisateur()->getKey();

        if (RateLimiter::tooManyAttempts($cle, self::TENTATIVES_PAR_MINUTE)) {
            $this->message = __('licence.message_trop_de_requetes');
            $this->erreur = true;

            return false;
        }

        RateLimiter::hit($cle, 60);

        return true;
    }

    private function annoncer(ReponseLicence $reponse, string $cleSucces): void
    {
        if ($reponse->estValide()) {
            $this->message = __($cleSucces);
            $this->erreur = false;

            return;
        }

        $this->erreur = true;
        $this->message = match (true) {
            $reponse->estRefusee() => __('licence.refus.'.$this->codeConnu((string) $reponse->erreur), ['max' => $reponse->maxActivations]),
            $reponse->cleProduitRefusee() => __('licence.message_cle_produit'),
            $reponse->resultat === ReponseLicence::REJETEE => __('licence.message_rejetee'),
            default => __('licence.message_injoignable'),
        };
    }

    /** Codes d'erreur du serveur connus de l'interface ; les autres tombent sur « refus ». */
    private function codeConnu(string $code): string
    {
        $connus = ['license_not_found', 'license_expired', 'license_suspended', 'license_revoked', 'max_activations_reached', 'not_activated'];

        return in_array($code, $connus, true) ? $code : 'refused';
    }

    private function masquer(string $cle): string
    {
        return $cle === '' ? '' : str_repeat('•', max(0, mb_strlen($cle) - 4)).mb_substr($cle, -4);
    }
}
