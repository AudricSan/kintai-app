<?php

declare(strict_types=1);

namespace Kintai\Contract;

use LogicException;

/**
 * Contrat d'un bundle (version {@see ContractVersion::COURANTE}). Un bundle étend cette classe et ne
 * déclare que ce qu'il apporte : tout est optionnel. Les chemins sont relatifs au dossier du bundle.
 *
 * Les déclarations sont lues au démarrage, une fois : pas d'effet de bord dans ces méthodes.
 * Ce qui est déclaré n'a d'effet, pour une organisation, que lorsque le bundle y est activé.
 */
abstract class Bundle
{
    private ?string $racine = null;

    /** Appelé par le noyau : dossier racine du bundle. */
    final public function installerDans(string $racine): void
    {
        $this->racine = $racine;
    }

    /** Dossier racine du bundle (pour résoudre des chemins en dehors des déclarations). */
    final protected function racine(): string
    {
        return $this->racine ?? throw new LogicException('Bundle non installé.');
    }

    /** Fichier de routes (préfixe /extensions/<slug>, noms bundle.<slug>.*, middlewares web, auth et bundle). */
    public function routes(): ?string
    {
        return null;
    }

    /** Dossier de vues (espace de noms = slug). */
    public function vues(): ?string
    {
        return null;
    }

    /** Dossier de langues (`fr.json`, `en.json`, `ja.json`). */
    public function langues(): ?string
    {
        return null;
    }

    /** Dossier de migrations par organisation (fichiers préfixés par le slug, voir la documentation). */
    public function migrations(): ?string
    {
        return null;
    }

    /**
     * Permissions : catégorie => actions. La catégorie vaut le slug (tirets en `_`) ou commence par `<slug>_`.
     *
     * @return array<string, list<string>>
     */
    public function permissions(): array
    {
        return [];
    }

    /** @return list<Navigation> */
    public function navigation(): array
    {
        return [];
    }

    /** @return list<Widget> */
    public function widgets(): array
    {
        return [];
    }

    /**
     * Écouteurs : classe d'événement => classes d'écouteurs (méthode `handle`). Exécutés seulement
     * pour une organisation où le bundle est actif.
     *
     * @return array<string, list<string>>
     */
    public function ecouteurs(): array
    {
        return [];
    }
}
