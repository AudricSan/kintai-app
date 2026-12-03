<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Apparence\MenuPrincipal;
use App\Apparence\Palette;
use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Écran « Apparence » (rôle global avec `admin.appearance`) : palette de l'organisation (avec aperçu, validation
 * stricte, contraste WCAG) et menu principal (ordre, visibilité). Formulaires classiques, sans JavaScript.
 * Le droit est revérifié à chaque action ; masquer une entrée du menu n'accorde ni ne retire aucun droit.
 */
final class ApparenceController extends Controller
{
    public function __construct(private readonly Palette $palette, private readonly MenuPrincipal $menu, private readonly Journal $journal) {}

    public function index(Request $request): View
    {
        $this->autoriser($request);

        $enregistree = $this->palette->enregistree();
        $clair = $enregistree['clair'] ?? Palette::CLAIR_PAR_DEFAUT;
        $sombre = $enregistree['sombre'] ?? Palette::SOMBRE_PAR_DEFAUT;
        $erreurs = [];
        $apercu = false;

        // Aperçu : valeurs de la requête (GET), appliquées à la page seulement si elles sont valides.
        if ($request->query('apercu') !== null) {
            $clair = $this->texte($request->query('clair'));
            $sombre = $this->texte($request->query('sombre'));
            $erreurs = $this->palette->erreurs($clair, $sombre);

            if ($erreurs === []) {
                $this->palette->memoriserApercu(['clair' => strtolower($clair), 'sombre' => strtolower($sombre)]);
                $apercu = true;
            }
        }

        return view('admin.apparence', [
            'clair' => $clair,
            'sombre' => $sombre,
            'erreurs' => $erreurs,
            'apercu' => $apercu,
            'entrees' => $this->entreesDuMenu(),
        ]);
    }

    public function enregistrerPalette(Request $request): RedirectResponse
    {
        $this->autoriser($request);

        $clair = $this->texte($request->input('clair'));
        $sombre = $this->texte($request->input('sombre'));
        $erreurs = $this->palette->erreurs($clair, $sombre);

        if ($erreurs !== []) {
            return redirect()->route('admin.appearance', ['apercu' => 1, 'clair' => $clair, 'sombre' => $sombre]);
        }

        $this->palette->definir($clair, $sombre);
        $this->journal->enregistrer(Actions::PALETTE_MODIFIEE, $request->user(), null, null, [
            'clair' => strtolower($clair),
            'sombre' => strtolower($sombre),
        ]);

        return redirect()->route('admin.appearance')->with('statut', __('appearance.palette_saved'));
    }

    public function reinitialiserPalette(Request $request): RedirectResponse
    {
        $this->autoriser($request);
        $this->palette->reinitialiser();
        $this->journal->enregistrer(Actions::PALETTE_REINITIALISEE, $request->user());

        return redirect()->route('admin.appearance')->with('statut', __('appearance.palette_reset'));
    }

    public function enregistrerMenu(Request $request): RedirectResponse
    {
        $this->autoriser($request);

        $positions = $request->input('position');
        $visibles = $request->input('visible');
        $positions = is_array($positions) ? $positions : [];
        $visibles = is_array($visibles) ? $visibles : [];

        $classees = [];

        foreach ($this->menu->catalogue() as $index => $entree) {
            $position = $positions[$entree['cle']] ?? null;
            $classees[$entree['cle']] = [is_numeric($position) ? (int) $position : $index + 1, $index];
        }

        uasort($classees, fn (array $a, array $b): int => $a <=> $b);

        $masquees = [];

        foreach ($this->menu->catalogue() as $entree) {
            if (! $entree['obligatoire'] && ! array_key_exists($entree['cle'], $visibles)) {
                $masquees[] = $entree['cle'];
            }
        }

        $this->menu->definir(array_keys($classees), $masquees);
        $this->journal->enregistrer(Actions::MENU_MODIFIE, $request->user(), null, null, [
            'ordre' => array_keys($classees),
            'masquees' => $masquees,
        ]);

        return redirect()->route('admin.appearance')->with('statut', __('appearance.menu_saved'));
    }

    public function reinitialiserMenu(Request $request): RedirectResponse
    {
        $this->autoriser($request);
        $this->menu->reinitialiser();
        $this->journal->enregistrer(Actions::MENU_REINITIALISE, $request->user());

        return redirect()->route('admin.appearance')->with('statut', __('appearance.menu_reset'));
    }

    /** @return list<array{cle: string, libelle: string, obligatoire: bool, position: int, visible: bool}> */
    private function entreesDuMenu(): array
    {
        $catalogue = $this->menu->catalogue();
        $ordre = array_flip($this->menu->ordre());
        $masquees = $this->menu->masquees();

        $entrees = [];

        foreach ($catalogue as $index => $entree) {
            $entrees[] = $entree + ['rang' => $ordre[$entree['cle']] ?? PHP_INT_MAX, 'index' => $index];
        }

        usort($entrees, fn (array $a, array $b): int => [$a['rang'], $a['index']] <=> [$b['rang'], $b['index']]);

        return array_map(fn (array $e, int $i): array => [
            'cle' => $e['cle'],
            'libelle' => $e['libelle'],
            'obligatoire' => $e['obligatoire'],
            'position' => $i + 1,
            'visible' => $e['obligatoire'] || ! in_array($e['cle'], $masquees, true),
        ], $entrees, array_keys($entrees));
    }

    private function texte(mixed $valeur): string
    {
        return is_string($valeur) ? trim($valeur) : '';
    }

    /** Rôle global exigé (la permission `admin.*` ne vaut pas par magasin). */
    private function autoriser(Request $request): void
    {
        $utilisateur = $request->user();

        abort_unless($utilisateur instanceof User && Permissions::allows($utilisateur, 'admin.appearance'), 403);
    }
}
