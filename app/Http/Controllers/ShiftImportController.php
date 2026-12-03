<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Models\ShiftImportAlias;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\Import\GridImportException;
use App\Services\Shifts\Import\GridShiftParser;
use App\Services\Shifts\Import\ImportedFileStore;
use App\Services\Shifts\Import\NameNormalizer;
use App\Services\Shifts\Import\PlannedRow;
use App\Services\Shifts\Import\ShiftImporter;
use App\Services\Shifts\Import\ShiftImportPlanner;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Import Excel de shifts (grille japonaise) : envoi, aperçu (rien n'est écrit), alias de noms, confirmation.
 *
 * Le magasin et le fichier de l'import en cours viennent de la session, jamais d'un champ du client ; le fichier est
 * relu à la confirmation. Chaque requête revérifie `shifts.import` sur ce magasin ; les écritures passent par ShiftWriter.
 */
final class ShiftImportController extends Controller
{
    private const SESSION = 'shift_import';

    public function __construct(
        private readonly ImportedFileStore $fichiers,
        private readonly GridShiftParser $parseur,
        private readonly ShiftImportPlanner $planificateur,
        private readonly ShiftImporter $importeur,
    ) {}

    public function formulaire(Request $request): View
    {
        return view('shifts.import.form', ['magasins' => $this->magasinsImportables($this->acteur($request))]);
    }

    public function envoyer(Request $request): RedirectResponse
    {
        $acteur = $this->acteur($request);
        $donnees = $request->validate([
            'magasin' => ['required', 'integer'],
            'fichier' => ['required', 'file', 'max:5120', 'extensions:xlsx'],
        ]);

        // Magasin vérifié par la permission (jamais l'identifiant brut) : hors périmètre = 403.
        $store = $this->magasinAutorise($acteur, (int) $donnees['magasin']);
        $fichier = $request->file('fichier');
        abort_unless($fichier !== null && ! is_array($fichier), 422);

        $retour = fn (string $message): RedirectResponse => back()->withInput(['magasin' => $store->id])->withErrors(['fichier' => $message]);

        try {
            [$annee, $mois] = GridShiftParser::periodFromFileName($fichier->getClientOriginalName());
        } catch (GridImportException) {
            return $retour(__('shifts_import.error_file_name'));
        }

        try {
            // Lecture d'essai : un fichier illisible est refusé avant d'être gardé.
            $this->parseur->parse((string) $fichier->getRealPath(), $annee, $mois);
        } catch (GridImportException) {
            return $retour(__('shifts_import.error_unreadable'));
        }

        $this->oublierEnCours($request);
        $chemin = $this->fichiers->put($fichier);
        $request->session()->put(self::SESSION, ['chemin' => $chemin, 'store_id' => $store->id, 'annee' => $annee, 'mois' => $mois]);

        return to_route('shifts.import.preview');
    }

    public function apercu(Request $request): View|RedirectResponse
    {
        $acteur = $this->acteur($request);
        $enCours = $this->enCours($request, $acteur);

        if ($enCours === null) {
            return to_route('shifts.import.form')->withErrors(['fichier' => __('shifts_import.expired')]);
        }

        [$store, $chemin, $annee, $mois] = $enCours;

        try {
            $lecture = $this->parseur->parse($chemin, $annee, $mois);
        } catch (GridImportException) {
            $this->oublierEnCours($request);

            return to_route('shifts.import.form')->withErrors(['fichier' => __('shifts_import.error_unreadable')]);
        }

        $lignes = $this->planificateur->plan($store, $lecture);

        return view('shifts.import.preview', [
            'store' => $store,
            'annee' => $annee,
            'mois' => $mois,
            'lignes' => $lignes,
            'avertissements' => $lecture->warnings,
            'inconnus' => $this->nomsInconnus($lignes),
            'employes' => $this->planificateur->activeEmployees($store),
            'importables' => count(array_filter($lignes, fn (PlannedRow $l): bool => $l->writable())),
        ]);
    }

    public function alias(Request $request): RedirectResponse
    {
        $acteur = $this->acteur($request);
        $enCours = $this->enCours($request, $acteur);
        abort_if($enCours === null, 404);

        [$store, $chemin, $annee, $mois] = $enCours;
        $request->validate(['alias' => ['nullable', 'array'], 'alias.*' => ['nullable', 'integer']]);

        try {
            $lecture = $this->parseur->parse($chemin, $annee, $mois);
        } catch (GridImportException) {
            return to_route('shifts.import.preview');
        }

        // Noms connus du fichier uniquement (clé = empreinte du nom normalisé) ; employés actifs du magasin uniquement.
        $noms = [];
        foreach ($lecture->shifts as $ligne) {
            $noms[sha1(NameNormalizer::normalize($ligne->nomExcel))] = $ligne->nomExcel;
        }
        $employes = $this->planificateur->activeEmployees($store)->keyBy('id');

        foreach ((array) $request->input('alias', []) as $empreinte => $userId) {
            $nom = $noms[(string) $empreinte] ?? null;
            $employe = $employes->get((int) $userId);

            if ($nom === null || $employe === null) {
                continue;
            }

            ShiftImportAlias::query()->updateOrCreate(
                ['store_id' => $store->id, 'nom_normalise' => NameNormalizer::normalize($nom)],
                ['nom_excel' => $nom, 'user_id' => $employe->id],
            );
        }

        return to_route('shifts.import.preview');
    }

    public function confirmer(Request $request): View|RedirectResponse
    {
        $acteur = $this->acteur($request);
        $enCours = $this->enCours($request, $acteur);

        if ($enCours === null) {
            return to_route('shifts.import.form')->withErrors(['fichier' => __('shifts_import.expired')]);
        }

        [$store, $chemin, $annee, $mois] = $enCours;

        try {
            // Le fichier stocké est relu : aucune ligne ne vient du client, et l'état de la base est réévalué.
            $lecture = $this->parseur->parse($chemin, $annee, $mois);
        } catch (GridImportException) {
            $this->oublierEnCours($request);

            return to_route('shifts.import.form')->withErrors(['fichier' => __('shifts_import.error_unreadable')]);
        }

        try {
            $rapport = $this->importeur->apply($acteur, $store, $this->planificateur->plan($store, $lecture));
        } catch (AuthorizationException) {
            abort(403);
        }

        // Aucun nom dans les journaux : décomptes et magasin seulement.
        Log::info('Import Excel de shifts terminé.', [
            'store_id' => $store->id,
            'crees' => count($rapport->created),
            'reaffectes' => count($rapport->reassigned),
            'ignores' => count($rapport->skipped),
        ]);

        // Journal d'activité : décomptes seulement (chaque shift est déjà journalisé par ShiftWriter).
        app(Journal::class)->enregistrer(Actions::IMPORT_TERMINE, $acteur, null, $store->id, [
            'crees' => count($rapport->created),
            'reaffectes' => count($rapport->reassigned),
            'ignores' => count($rapport->skipped),
        ]);

        $this->oublierEnCours($request);

        return view('shifts.import.report', ['store' => $store, 'rapport' => $rapport, 'avertissements' => $lecture->warnings]);
    }

    public function annuler(Request $request): RedirectResponse
    {
        $this->acteur($request);
        $this->oublierEnCours($request);

        return to_route('shifts.index');
    }

    /**
     * Import en cours de cette session, après revérification du droit sur son magasin.
     *
     * @return array{0: Store, 1: string, 2: int, 3: int}|null
     */
    private function enCours(Request $request, User $acteur): ?array
    {
        $etat = $request->session()->get(self::SESSION);
        if (! is_array($etat)) {
            return null;
        }

        $store = $this->magasinAutorise($acteur, (int) ($etat['store_id'] ?? 0));
        $chemin = $this->fichiers->absolutePath((string) ($etat['chemin'] ?? ''));

        if ($chemin === null) {
            $request->session()->forget(self::SESSION);

            return null;
        }

        return [$store, $chemin, (int) $etat['annee'], (int) $etat['mois']];
    }

    private function oublierEnCours(Request $request): void
    {
        $etat = $request->session()->pull(self::SESSION);

        if (is_array($etat) && isset($etat['chemin'])) {
            $this->fichiers->forget((string) $etat['chemin']);
        }
    }

    /**
     * Noms du fichier sans employé, un par nom normalisé : empreinte => nom lu.
     *
     * @param  list<PlannedRow>  $lignes
     * @return array<string, string>
     */
    private function nomsInconnus(array $lignes): array
    {
        $noms = [];
        foreach ($lignes as $ligne) {
            if ($ligne->status === PlannedRow::UNKNOWN_EMPLOYEE) {
                $noms[sha1(NameNormalizer::normalize($ligne->shift->nomExcel))] ??= $ligne->shift->nomExcel;
            }
        }

        return $noms;
    }

    /** @return Collection<int, Store> */
    private function magasinsImportables(User $acteur): Collection
    {
        $perimetre = Permissions::storeIdsFor($acteur, 'shifts.import');

        return Store::query()
            ->when($perimetre !== null, fn ($q) => $q->whereIn('id', $perimetre))
            ->orderBy('nom')
            ->get();
    }

    private function magasinAutorise(User $acteur, int $storeId): Store
    {
        abort_unless(Permissions::allows($acteur, 'shifts.import', $storeId), 403);

        return Store::query()->findOrFail($storeId);
    }

    private function acteur(Request $request): User
    {
        $acteur = $request->user();
        abort_unless($acteur instanceof User, 401);

        return $acteur;
    }
}
