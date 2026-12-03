<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Admin\ApercuBundles;
use App\Auth\Permissions;
use App\Licence\QuotaDepasse;
use App\Livewire\Concerns\AutorisePermissions;
use App\Models\Organization;
use App\Plugins\BundleActivator;
use App\Plugins\BundleIndisponible;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Kintai\Contract\Administration\ActionsAdminBundles;
use Kintai\Contract\Manifest;
use Livewire\Component;
use Throwable;

/**
 * Écran d'administration des bundles (rôle global avec `admin.bundles`) : liste, état, avertissements, activation
 * et désactivation **pour l'organisation courante seulement** (jamais d'identifiant d'organisation venu du
 * client : c'est `tenant()`). Le marché et l'installation vivent dans un composant optionnel qui ajoute ses
 * boutons par {@see ActionsAdminBundles}. Chaque action revérifie les droits.
 */
class Bundles extends Component
{
    use AutorisePermissions;

    public string $message = '';

    public bool $erreur = false;

    public function mount(): void
    {
        $this->autoriser('admin.bundles');
    }

    public function activer(string $slug, BundleActivator $activateur): void
    {
        $this->autoriser('admin.bundles');
        $organisation = $this->organisation();
        $this->slugValide($slug);

        try {
            $activateur->activer($organisation, $slug);
        } catch (BundleIndisponible|QuotaDepasse $e) {
            $this->annoncer($e->getMessage(), true);

            return;
        } catch (Throwable $e) {
            // Migration du bundle en échec, etc. : rien n'est activé (le schéma passe d'abord) ; détail dans le journal.
            Log::warning("Activation du bundle {$slug} impossible : {$e->getMessage()}", ['bundle' => $slug]);
            $this->annoncer(__('bundles.message_failed', ['bundle' => $slug]), true);

            return;
        }

        $this->annoncer(__('bundles.message_activated', ['bundle' => $slug]), false);
    }

    public function desactiver(string $slug, BundleActivator $activateur, ApercuBundles $apercu): void
    {
        $this->autoriser('admin.bundles');
        $organisation = $this->organisation();
        $this->slugValide($slug);

        if (! $apercu->peutDesactiver($slug)) {
            $this->annoncer(__('bundles.message_not_active', ['bundle' => $slug]), true);

            return;
        }

        $activateur->desactiver($organisation, $slug);
        $this->annoncer(__('bundles.message_deactivated', ['bundle' => $slug]), false);
    }

    public function render(ApercuBundles $apercu, ActionsAdminBundles $registre): View
    {
        $this->autoriser('admin.bundles');
        $utilisateur = $this->utilisateur();

        return view('livewire.admin.bundles', [
            'bundles' => $apercu->lignes(),
            // Boutons ajoutés par un composant optionnel, filtrés par la permission qu'ils demandent (rôle global).
            'actions' => array_values(array_filter(
                $registre->toutes(),
                fn ($action): bool => $action->permission === null || Permissions::allows($utilisateur, $action->permission),
            )),
        ])->layout('layouts.app', ['titre' => __('bundles.title'), 'large' => true]);
    }

    /** L'organisation de la requête (jamais celle d'un paramètre du client). */
    private function organisation(): Organization
    {
        $organisation = tenant();

        abort_unless($organisation instanceof Organization, 404);

        return $organisation;
    }

    private function slugValide(string $slug): void
    {
        abort_unless(preg_match(Manifest::SLUG, $slug) === 1, 404);
    }

    private function annoncer(string $message, bool $erreur): void
    {
        $this->message = $message;
        $this->erreur = $erreur;
    }
}
