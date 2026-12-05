<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AutorisePermissions;
use App\Onboarding\EtapeOnboarding;
use App\Onboarding\Etapes;
use App\Onboarding\EtatOnboarding;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Assistant d'initialisation de l'organisation (rôle global avec `admin.onboarding`) : une étape à la fois,
 * puis un récapitulatif toujours en dernier. L'identifiant d'étape vient du client : il est revalidé contre
 * la liste des étapes disponibles à chaque action, et chaque action revérifie les droits.
 */
class Onboarding extends Component
{
    use AutorisePermissions;

    /** Écran de récapitulatif, toujours le dernier. */
    public const RECAP = 'recap';

    public string $etape = self::RECAP;

    /** @var array<string, mixed> */
    public array $saisie = [];

    /** @var array<string, string> clés de traduction par champ */
    public array $erreurs = [];

    public function mount(EtatOnboarding $etat): void
    {
        $this->autoriser('admin.onboarding');

        $courante = $etat->etapeCourante($this->ids(false));
        $this->aller($courante === '' ? self::RECAP : $courante);
    }

    public function suivante(): void
    {
        $this->autoriser('admin.onboarding');
        $this->avancer();
    }

    public function precedente(): void
    {
        $this->autoriser('admin.onboarding');
        $ids = $this->ids();
        $position = array_search($this->etapeValide(), $ids, true);

        $this->aller($ids[max(0, (int) $position - 1)]);
    }

    public function passer(EtatOnboarding $etat): void
    {
        $this->autoriser('admin.onboarding');
        $etape = $this->etapeConcrete();

        if ($etape === null) {
            return;
        }

        $etat->marquer($etape->id(), EtatOnboarding::PASSEE);
        $this->avancer();
    }

    public function enregistrer(EtatOnboarding $etat): void
    {
        $this->autoriser('admin.onboarding');
        $etape = $this->etapeConcrete();

        if ($etape === null) {
            return;
        }

        $this->erreurs = $etape->enregistrer($this->saisie);

        if ($this->erreurs !== []) {
            return;
        }

        $etat->marquer($etape->id(), EtatOnboarding::FAITE);
        $this->avancer();
    }

    public function terminer(EtatOnboarding $etat): void
    {
        $this->autoriser('admin.onboarding');

        if ($this->etapeValide() !== self::RECAP) {
            return;
        }

        $etat->terminer();
        $this->redirectRoute('home');
    }

    public function ignorer(EtatOnboarding $etat): void
    {
        $this->autoriser('admin.onboarding');
        $etat->ignorer();
        $this->redirectRoute('home');
    }

    public function render(EtatOnboarding $etat): View
    {
        $this->autoriser('admin.onboarding');
        $etapes = Etapes::disponibles();
        $courante = $this->etapeConcrete();

        return view('livewire.admin.onboarding', [
            'courante' => $courante,
            'total' => count($etapes) + 1,
            'position' => array_search($this->etapeValide(), $this->ids(), true) + 1,
            'recapitulatif' => array_map(static fn (EtapeOnboarding $e): array => [
                'id' => $e->id(),
                'titre' => $e->titre(),
                'statut' => $etat->statut($e->id()),
                'resume' => $e->resume(),
            ], $etapes),
            'peutPrecedente' => $this->etapeValide() !== ($this->ids()[0]),
        ])->layout('layouts.app', ['titre' => __('onboarding.title'), 'large' => true]);
    }

    /** @return list<string> identifiants des étapes disponibles, suivis du récapitulatif. */
    private function ids(bool $avecRecap = true): array
    {
        $ids = array_map(static fn (EtapeOnboarding $e): string => $e->id(), Etapes::disponibles());

        return $avecRecap ? [...$ids, self::RECAP] : $ids;
    }

    /** Étape courante, ramenée au récapitulatif si l'identifiant reçu du client n'existe pas. */
    private function etapeValide(): string
    {
        if (! in_array($this->etape, $this->ids(), true)) {
            $this->etape = self::RECAP;
        }

        return $this->etape;
    }

    private function etapeConcrete(): ?EtapeOnboarding
    {
        $id = $this->etapeValide();

        return $id === self::RECAP ? null : Etapes::trouver($id);
    }

    private function avancer(): void
    {
        $ids = $this->ids();
        $position = array_search($this->etapeValide(), $ids, true);

        $this->aller($ids[min(count($ids) - 1, (int) $position + 1)]);
    }

    private function aller(string $id): void
    {
        $this->etape = $id;
        $this->erreurs = [];
        $this->saisie = Etapes::trouver($id)?->donnees() ?? [];
    }
}
