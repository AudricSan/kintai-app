<?php

declare(strict_types=1);

namespace Kintai\Bundles\DemandeTest;

use Kintai\Contract\Demandes\Champ;
use Kintai\Contract\Demandes\DemandeVue;
use Kintai\Contract\Demandes\DonneesInvalides;
use Kintai\Contract\Demandes\Statut;
use Kintai\Contract\Demandes\TypeDeDemande;
use RuntimeException;

final class TypeConge implements TypeDeDemande
{
    public function cle(): string
    {
        return 'conge';
    }

    public function libelle(): string
    {
        return 'Congé de test';
    }

    public function permissionDemander(): string
    {
        return 'demande_test.request';
    }

    public function permissionApprouver(): string
    {
        return 'demande_test.approve';
    }

    public function champs(): array
    {
        return [
            new Champ('debut', Champ::DATE, 'Début', true),
            new Champ('fin', Champ::DATE, 'Fin', true),
            new Champ('motif', Champ::TEXTE_LONG, 'Motif', false, 200),
        ];
    }

    public function valider(array $donnees, int $demandeurId, int $storeId, ?int $demandeId): array
    {
        if ((string) $donnees['fin'] < (string) $donnees['debut']) {
            throw new DonneesInvalides(['fin' => 'La fin précède le début.']);
        }

        return [
            'debut' => (string) $donnees['debut'],
            'fin' => (string) $donnees['fin'],
            'motif' => trim((string) ($donnees['motif'] ?? '')),
        ];
    }

    public function resume(DemandeVue $demande): string
    {
        return $demande->donnees['debut'].' → '.$demande->donnees['fin'];
    }

    public function apresChangement(DemandeVue $demande, ?Statut $ancien): void
    {
        if (Etat::$echouer) {
            throw new RuntimeException('Échec voulu du bundle.');
        }

        Etat::$journal[] = [$demande->id, $ancien?->value, $demande->statut->value];

        if ($demande->statut === Statut::Approuvee) {
            Etat::$absences[$demande->id] = [$demande->demandeurId, (string) $demande->donnees['debut'], (string) $demande->donnees['fin']];
        } else {
            unset(Etat::$absences[$demande->id]);
        }
    }
}
