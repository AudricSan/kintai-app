<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Activite\Actions;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\ActivityLog;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Écran « Journal d'activité » (rôle global avec `admin.activity`) : qui a fait quoi, quand, sur quoi, dans quel
 * magasin. Filtres instantanés (période, utilisateur, action, magasin) et pagination précédent/suivant. Un filtre
 * forgé ne filtre rien (voir `ActivityLog::filtres`). Lecture seule : aucune action n'écrit ici.
 */
class JournalActivite extends Component
{
    use AutorisePermissions;

    private const PAR_PAGE = 25;

    public string $du = '';

    public string $au = '';

    public string $utilisateur = '';

    public string $action = '';

    public string $magasin = '';

    public int $page = 1;

    public function mount(): void
    {
        $this->autoriser('admin.activity');
    }

    /** Tout changement de filtre revient à la première page. */
    public function updated(string $propriete): void
    {
        if ($propriete !== 'page') {
            $this->page = 1;
        }
    }

    public function precedente(): void
    {
        $this->autoriser('admin.activity');
        $this->page = max(1, $this->page - 1);
    }

    public function suivante(): void
    {
        $this->autoriser('admin.activity');
        $this->page++;
    }

    public function render(): View
    {
        $this->autoriser('admin.activity');

        $requete = ActivityLog::query()->filtres([
            'du' => $this->du,
            'au' => $this->au,
            'user_id' => $this->utilisateur,
            'action' => $this->action,
            'store_id' => $this->magasin,
        ]);

        $total = (clone $requete)->count();
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = max(1, min($this->page, $pages));

        $lignes = $requete->with('acteur:id,nom')->orderByDesc('id')->forPage($page, self::PAR_PAGE)->get();

        return view('livewire.admin.journal-activite', [
            'lignes' => $lignes,
            'total' => $total,
            'pageCourante' => $page,
            'pages' => $pages,
            'actions' => Actions::toutes(),
            'utilisateurs' => User::query()->orderBy('nom')->get(['id', 'nom']),
            'magasins' => Store::query()->orderBy('nom')->get(['id', 'nom']),
            'nomsMagasins' => Store::query()->pluck('nom', 'id'),
        ])->layout('layouts.app', ['titre' => __('activity.title')]);
    }
}
