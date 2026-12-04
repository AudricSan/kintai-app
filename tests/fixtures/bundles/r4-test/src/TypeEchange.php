<?php

declare(strict_types=1);

namespace Kintai\Bundles\R4Test;

use Kintai\Contract\Demandes\Champ;
use Kintai\Contract\Demandes\DemandeVue;
use Kintai\Contract\Demandes\DestinatairesSupplementaires;
use Kintai\Contract\Demandes\RefusDelegue;
use Kintai\Contract\Demandes\Statut;
use Kintai\Contract\Demandes\TypeDeDemande;

/** Échange avec un collègue (champ `collegue`) : le collègue est notifié et peut refuser. */
final class TypeEchange implements DestinatairesSupplementaires, RefusDelegue, TypeDeDemande
{
    public function cle(): string
    {
        return 'echange';
    }

    public function libelle(): string
    {
        return 'Échange de test';
    }

    public function permissionDemander(): string
    {
        return 'r4_test.request';
    }

    public function permissionApprouver(): string
    {
        return 'r4_test.approve';
    }

    public function champs(): array
    {
        return [new Champ('collegue', Champ::ENTIER, 'Collègue', true)];
    }

    public function valider(array $donnees, int $demandeurId, int $storeId, ?int $demandeId): array
    {
        return ['collegue' => (int) $donnees['collegue']];
    }

    public function resume(DemandeVue $demande): string
    {
        return 'échange avec #'.$demande->donnees['collegue'];
    }

    public function apresChangement(DemandeVue $demande, ?Statut $ancien): void {}

    public function destinatairesSupplementaires(DemandeVue $demande, Statut $nouveau): array
    {
        return [(int) $demande->donnees['collegue']];
    }

    public function peutRefuser(DemandeVue $demande, int $acteurId): bool
    {
        if (Etat::$delegueLeve) {
            throw new \RuntimeException('boum');
        }

        return (int) $demande->donnees['collegue'] === $acteurId;
    }
}
