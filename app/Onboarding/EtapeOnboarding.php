<?php

declare(strict_types=1);

namespace App\Onboarding;

/** Une étape de l'assistant d'initialisation d'une organisation. */
interface EtapeOnboarding
{
    /** Identifiant stable (organisation, magasin, mail, ...). */
    public function id(): string;

    /** Titre affiché (déjà traduit). */
    public function titre(): string;

    /**
     * Valeurs actuelles pour pré-remplir le formulaire.
     *
     * @return array<string, mixed>
     */
    public function donnees(): array;

    /**
     * Valide et enregistre la saisie.
     *
     * @param  array<string, mixed>  $saisie
     * @return array<string, string> erreurs (clé de traduction par champ), vide si tout va bien
     */
    public function enregistrer(array $saisie): array;

    /** Résumé de ce qui est configuré, ou null si rien. */
    public function resume(): ?string;

    /** Faux si l'étape n'a pas de sens ici (ex. mode ou bundle absent). */
    public function disponible(): bool;
}
