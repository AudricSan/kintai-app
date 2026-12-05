<?php

declare(strict_types=1);

namespace App\Onboarding\Etapes;

use App\Models\Organization;
use App\Onboarding\ErreursSaisie;
use App\Onboarding\EtapeOnboarding;
use LogicException;

/**
 * Étape « Organisation » : nom (colonne `nom`), e-mail de support et adresse publique (colonne JSON `data`).
 * L'organisation modifiée est toujours celle du tenant courant, jamais un identifiant venu du client.
 */
final class EtapeOrganisation implements EtapeOnboarding
{
    public function id(): string
    {
        return 'organisation';
    }

    public function titre(): string
    {
        return __('onboarding.org_title');
    }

    public function donnees(): array
    {
        $organisation = $this->organisation();

        return [
            'nom' => $organisation->nom,
            'email_support' => (string) ($organisation->email_support ?? ''),
            'url_publique' => (string) ($organisation->url_publique ?? ''),
        ];
    }

    public function enregistrer(array $saisie): array
    {
        $donnees = [
            'nom' => $this->texte($saisie['nom'] ?? null),
            'email_support' => $this->texte($saisie['email_support'] ?? null),
            'url_publique' => $this->texte($saisie['url_publique'] ?? null),
        ];

        if ($donnees['url_publique'] !== null) {
            $donnees['url_publique'] = rtrim($donnees['url_publique'], '/');
        }

        $erreurs = ErreursSaisie::valider($donnees, [
            'nom' => ['required', 'string', 'max:100'],
            'email_support' => ['nullable', 'string', 'max:255', 'email'],
            'url_publique' => ['nullable', 'string', 'max:255', 'url:http,https'],
        ]);

        if ($erreurs !== []) {
            return $erreurs;
        }

        $organisation = $this->organisation();
        $organisation->nom = (string) $donnees['nom'];
        // Hors colonnes réelles : le modèle les range dans la colonne JSON `data`.
        $organisation->email_support = $donnees['email_support'];
        $organisation->url_publique = $donnees['url_publique'];
        $organisation->save();

        return [];
    }

    public function resume(): string
    {
        return $this->organisation()->nom;
    }

    public function disponible(): bool
    {
        return true;
    }

    /** Valeur texte nettoyée ; null si absente, vide ou pas une chaîne (la validation refuse ensuite un nom absent). */
    private function texte(mixed $valeur): ?string
    {
        if (! is_string($valeur)) {
            return null;
        }

        $valeur = trim($valeur);

        return $valeur === '' ? null : $valeur;
    }

    private function organisation(): Organization
    {
        $organisation = tenant();

        if (! $organisation instanceof Organization) {
            throw new LogicException('Aucune organisation initialisée.');
        }

        // Relue en base : l'instance du tenant peut dater de l'initialisation.
        return Organization::query()->findOrFail($organisation->getTenantKey());
    }
}
