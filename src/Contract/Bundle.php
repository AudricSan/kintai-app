<?php

declare(strict_types=1);

namespace Kintai\Contract;

use Kintai\Contract\Absences\FournisseurAbsences;
use Kintai\Contract\Cron\TacheCron;
use Kintai\Contract\Demandes\TypeDeDemande;
use Kintai\Contract\Magasins\FonctionMagasin;
use Kintai\Contract\Notifications\TypeDeNotification;
use Kintai\Contract\Pointage\FournisseurPointages;
use Kintai\Contract\Profil\SectionProfil;
use Kintai\Contract\Ventes\FournisseurVentes;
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

    /**
     * Fichier de routes de l'API REST (révision 2 du contrat) : préfixe `/api/v1/extensions/<slug>`, noms
     * `api.v1.bundle.<slug>.*`, sans session, derrière le jeton Bearer, le plafond de requêtes et l'activation du
     * bundle. L'utilisateur du jeton est `$request->user()`.
     */
    public function routesApi(): ?string
    {
        return null;
    }

    /**
     * Événements de webhook sortant que ce bundle émet (révision 2) : noms `<slug>.<evenement>`. Il les émet avec
     * `app(\App\Webhooks\Webhooks::class)->emettre($nom, $donnees)` ; l'administrateur s'y abonne dans l'écran des webhooks.
     *
     * @return list<string>
     */
    public function evenementsWebhook(): array
    {
        return [];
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

    /**
     * Types de demande (révision 1 du contrat) : le noyau porte leur cycle de vie et leurs écrans. Les permissions
     * d'un type doivent être du noyau ou déclarées par ce bundle. Un type n'existe que pour une organisation où le bundle est actif.
     *
     * @return list<TypeDeDemande>
     */
    public function typesDeDemande(): array
    {
        return [];
    }

    /**
     * Fournisseurs d'absences (révision 1 du contrat), lus par le planning et la création de shifts. Seuls ceux des
     * bundles actifs sur l'organisation sont interrogés.
     *
     * @return list<FournisseurAbsences>
     */
    public function fournisseursAbsences(): array
    {
        return [];
    }

    /**
     * Fournisseurs de pointages (révision 3), lus par le noyau. Seuls ceux des bundles actifs sur l'organisation sont interrogés.
     *
     * @return list<FournisseurPointages>
     */
    public function fournisseursPointages(): array
    {
        return [];
    }

    /**
     * Fournisseurs de ventes (révision 3), lus par le noyau. Seuls ceux des bundles actifs sur l'organisation sont interrogés.
     *
     * @return list<FournisseurVentes>
     */
    public function fournisseursVentes(): array
    {
        return [];
    }

    /**
     * Tâches périodiques (révision 3) : exécutées pour chaque organisation active où le bundle est activé.
     *
     * @return list<TacheCron>
     */
    public function tachesCron(): array
    {
        return [];
    }

    /**
     * Sections ajoutées à la fiche d'un employé (révision 3), filtrées par activation et par permission.
     *
     * @return list<SectionProfil>
     */
    public function sectionsProfil(): array
    {
        return [];
    }

    /**
     * Fonctions ajoutées aux magasins (révision 3), filtrées par activation et par permission.
     *
     * @return list<FonctionMagasin>
     */
    public function fonctionsMagasin(): array
    {
        return [];
    }

    /**
     * Types de notification (révision 4) : réglables par l'utilisateur dans ses préférences (canaux in-app et e-mail),
     * utilisables avec `Notifications\Notificateur`. Seuls ceux des bundles actifs sur l'organisation existent.
     *
     * @return list<TypeDeNotification>
     */
    public function typesNotification(): array
    {
        return [];
    }
}
