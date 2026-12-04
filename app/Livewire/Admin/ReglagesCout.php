<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AutorisePermissions;
use App\Services\Shifts\Majorations;
use App\Services\Shifts\ReglagesCout as ReglagesCoutService;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Écran « Coûts » (rôle global avec `salaries.manage`) : plage de nuit, majorations de nuit et de jour férié, jours fériés
 * de l'organisation. La validation métier reste dans `Majorations` ; l'écriture et le journal dans `ReglagesCout`.
 */
class ReglagesCout extends Component
{
    use AutorisePermissions;

    private const MAX_FERIES = 200;

    public string $nuitDebut = '22:00';

    public string $nuitFin = '05:00';

    /** Saisis en texte : une valeur non numérique donne une erreur de validation, pas une exception de typage. */
    public string $nuitPourcent = '100';

    public string $feriePourcent = '100';

    /** @var list<string> Jours Y-m-d, triés. */
    public array $feries = [];

    public string $nouveauJour = '';

    public bool $enregistre = false;

    public function mount(ReglagesCoutService $reglages): void
    {
        $this->autoriser('salaries.manage');

        $lu = $reglages->lire();
        $this->nuitDebut = $lu->nuitDebut;
        $this->nuitFin = $lu->nuitFin;
        $this->nuitPourcent = (string) $lu->nuitPourcent;
        $this->feriePourcent = (string) $lu->feriePourcent;
        $this->feries = $lu->feries;
        sort($this->feries);
    }

    public function ajouterFerie(): void
    {
        $this->autoriser('salaries.manage');
        $this->enregistre = false;

        $this->validate(['nouveauJour' => ['required', 'date_format:Y-m-d']]);

        if (in_array($this->nouveauJour, $this->feries, true)) {
            $this->addError('nouveauJour', __('cost_settings.error_duplicate'));

            return;
        }

        if (count($this->feries) >= self::MAX_FERIES) {
            $this->addError('nouveauJour', __('cost_settings.error_too_many'));

            return;
        }

        $this->feries[] = $this->nouveauJour;
        sort($this->feries);
        $this->nouveauJour = '';
    }

    public function retirerFerie(string $jour): void
    {
        $this->autoriser('salaries.manage');
        $this->enregistre = false;

        $this->feries = array_values(array_filter($this->feries, fn (string $existant): bool => $existant !== $jour));
    }

    public function enregistrer(ReglagesCoutService $reglages): void
    {
        $this->autoriser('salaries.manage');
        $this->enregistre = false;

        $donnees = $this->validate([
            'nuitDebut' => ['required', 'date_format:H:i'],
            'nuitFin' => ['required', 'date_format:H:i'],
            'nuitPourcent' => ['required', 'integer', 'between:100,'.Majorations::POURCENT_MAX],
            'feriePourcent' => ['required', 'integer', 'between:100,'.Majorations::POURCENT_MAX],
            'feries' => ['array', 'max:'.self::MAX_FERIES],
            'feries.*' => ['string', 'date_format:Y-m-d'],
        ]);

        try {
            $majorations = new Majorations(
                $donnees['nuitDebut'],
                $donnees['nuitFin'],
                (int) $donnees['nuitPourcent'],
                (int) $donnees['feriePourcent'],
                array_values(array_unique($donnees['feries'] ?? [])),
            );
        } catch (InvalidArgumentException) {
            // Filet : le contrôle de `Majorations` fait foi, ses messages ne sont pas traduits.
            $this->addError('nuitDebut', __('cost_settings.error_invalid'));

            return;
        }

        $reglages->definir($this->utilisateur(), $majorations);

        $this->feries = $majorations->feries;
        sort($this->feries);
        $this->enregistre = true;
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'nuitDebut' => __('cost_settings.night_start'),
            'nuitFin' => __('cost_settings.night_end'),
            'nuitPourcent' => __('cost_settings.night_percent'),
            'feriePourcent' => __('cost_settings.holiday_percent'),
            'nouveauJour' => __('cost_settings.new_holiday'),
            'feries' => __('cost_settings.holidays'),
            'feries.*' => __('cost_settings.holidays'),
        ];
    }

    public function render(): View
    {
        $this->autoriser('salaries.manage');

        return view('livewire.admin.reglages-cout')
            ->layout('layouts.app', ['titre' => __('cost_settings.title')]);
    }
}
