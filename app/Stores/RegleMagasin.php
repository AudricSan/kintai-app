<?php

declare(strict_types=1);

namespace App\Stores;

use App\Licence\QuotaDepasse;
use App\Models\Store;
use App\Rules\FuseauHoraire;
use Illuminate\Validation\Rule;

/**
 * Règles de validation et enregistrement d'un magasin, partagés par l'écran Magasins et l'assistant
 * d'initialisation : une seule définition, donc aucun écart de comportement entre les deux.
 */
final class RegleMagasin
{
    /**
     * Règles des champs communs (nom, code, fuseau, devise).
     *
     * @param  int|null  $ignorerId  magasin édité, exclu du contrôle d'unicité du code
     * @param  string|null  $deviseActuelle  devise déjà enregistrée du magasin édité, acceptée même hors liste
     * @return array<string, list<mixed>>
     */
    public static function regles(?int $ignorerId = null, ?string $deviseActuelle = null): array
    {
        return [
            'nom' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', Rule::unique('stores', 'code')->ignore($ignorerId)],
            'fuseau' => ['required', 'string', new FuseauHoraire],
            'devise' => ['required', 'string', Rule::in(Devises::codes($deviseActuelle))],
        ];
    }

    /**
     * Enregistre le magasin. Le plafond de la licence est appliqué à la création (événement `creating` du modèle) :
     * s'il est atteint, rien n'est écrit et le message traduit est renvoyé.
     *
     * @param  array<string, mixed>  $donnees  champs déjà validés
     * @return string|null message de quota dépassé, null si l'enregistrement a réussi
     */
    public static function enregistrer(Store $store, array $donnees): ?string
    {
        if (isset($donnees['devise']) && is_string($donnees['devise'])) {
            $donnees['devise'] = strtoupper($donnees['devise']);
        }

        try {
            $store->fill($donnees)->save();
        } catch (QuotaDepasse $e) {
            return $e->getMessage();
        }

        return null;
    }
}
