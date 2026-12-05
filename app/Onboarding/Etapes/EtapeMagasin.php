<?php

declare(strict_types=1);

namespace App\Onboarding\Etapes;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\ErreursSaisie;
use App\Onboarding\EtapeOnboarding;
use App\Stores\RegleMagasin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Étape « Magasin » : crée le premier magasin (règles et quota partagés avec l'écran Magasins via
 * {@see RegleMagasin}) et en fait membre l'utilisateur courant.
 *
 * Idempotence : l'identifiant du magasin créé par l'assistant est retenu dans les réglages de l'organisation.
 * Une nouvelle soumission met ce magasin à jour au lieu d'en créer un autre ; s'il a été supprimé entre-temps,
 * un nouveau est créé.
 */
final class EtapeMagasin implements EtapeOnboarding
{
    private const REGLAGE = 'onboarding.magasin_id';

    /** Champ de saisie => colonne d'adresse. */
    private const ADRESSE = [
        'rue' => 'adresse_rue',
        'ville' => 'adresse_ville',
        'code_postal' => 'adresse_code_postal',
        'pays' => 'adresse_pays',
    ];

    public function id(): string
    {
        return 'magasin';
    }

    public function titre(): string
    {
        return __('onboarding.store_title');
    }

    public function donnees(): array
    {
        $store = $this->magasinCree();

        return [
            'nom' => $store->nom ?? '',
            'code' => $store->code ?? '',
            'fuseau' => $store->fuseau ?? (string) config('app.timezone'),
            'devise' => $store->devise ?? 'JPY',
            'rue' => $store->adresse_rue ?? '',
            'ville' => $store->adresse_ville ?? '',
            'code_postal' => $store->adresse_code_postal ?? '',
            'pays' => $store->adresse_pays ?? '',
        ];
    }

    public function enregistrer(array $saisie): array
    {
        $existant = $this->magasinCree();
        $user = $this->utilisateur();
        abort_unless(
            $existant === null
                ? Permissions::allows($user, 'stores.create')
                : Permissions::allows($user, 'stores.update', $existant->id),
            403,
        );

        $donnees = [];
        foreach (['nom', 'code', 'fuseau', 'devise', ...array_keys(self::ADRESSE)] as $champ) {
            $valeur = $saisie[$champ] ?? null;
            $donnees[$champ] = is_string($valeur) ? trim($valeur) : '';
        }

        // Les devises de la liste sont en majuscules : « jpy » est accepté comme « JPY ».
        $donnees['devise'] = strtoupper($donnees['devise']);

        if ($donnees['code'] === '') {
            $donnees['code'] = self::proposerCode($donnees['nom'], $existant?->id);
        }

        $erreurs = ErreursSaisie::valider($donnees, [
            ...RegleMagasin::regles($existant?->id, $existant?->devise),
            'rue' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:255'],
            'code_postal' => ['nullable', 'string', 'max:20'],
            'pays' => ['nullable', 'string', 'max:100'],
        ]);

        if ($erreurs !== []) {
            return $erreurs;
        }

        $colonnes = ['nom' => $donnees['nom'], 'code' => $donnees['code'], 'fuseau' => $donnees['fuseau'], 'devise' => $donnees['devise']];
        foreach (self::ADRESSE as $champ => $colonne) {
            $colonnes[$colonne] = $donnees[$champ] === '' ? null : $donnees[$champ];
        }

        $store = $existant ?? new Store;
        $creation = ! $store->exists;

        $quota = DB::transaction(function () use ($store, $colonnes, $creation, $user): ?string {
            if (($message = RegleMagasin::enregistrer($store, $colonnes)) !== null) {
                return $message;
            }

            if ($creation) {
                $store->utilisateurs()->syncWithoutDetaching([$user->id => ['actif' => true]]);
                Setting::query()->updateOrCreate(['key' => self::REGLAGE], ['value' => (string) $store->id]);
            }

            return null;
        });

        if ($quota !== null) {
            return ['quota' => $quota];
        }

        $champs = array_values(array_diff(array_keys($store->getChanges()), ['updated_at']));

        if ($creation) {
            app(Journal::class)->enregistrer(Actions::MAGASIN_CREE, $user, $store, $store->id);
        } elseif ($champs !== []) {
            app(Journal::class)->enregistrer(Actions::MAGASIN_MODIFIE, $user, $store, $store->id, ['champs' => $champs]);
        }

        return [];
    }

    public function resume(): ?string
    {
        return $this->magasinCree()?->nom;
    }

    public function disponible(): bool
    {
        return true;
    }

    /**
     * Code de six caractères au plus (lettres et chiffres en majuscules) tiré du nom, rendu unique
     * par un suffixe numérique si besoin.
     *
     * @param  int|null  $ignorerId  magasin dont le code ne compte pas comme déjà pris
     */
    public static function proposerCode(string $nom, ?int $ignorerId = null): string
    {
        $base = substr(strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($nom))), 0, 6);
        $base = $base === '' ? 'MAG' : $base;
        $code = $base;

        for ($n = 2; self::codePris($code, $ignorerId); $n++) {
            $suffixe = (string) $n;
            $code = substr($base, 0, 6 - strlen($suffixe)).$suffixe;
        }

        return $code;
    }

    private static function codePris(string $code, ?int $ignorerId): bool
    {
        return Store::withTrashed()->where('code', $code)->when($ignorerId !== null, fn ($q) => $q->where('id', '!=', $ignorerId))->exists();
    }

    /** Magasin créé par l'assistant, s'il existe encore. */
    private function magasinCree(): ?Store
    {
        $id = Setting::query()->where('key', self::REGLAGE)->value('value');

        return is_numeric($id) ? Store::query()->find((int) $id) : null;
    }

    private function utilisateur(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
