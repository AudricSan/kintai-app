<?php

declare(strict_types=1);

namespace App\Demandes;

use App\Models\Demande;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Kintai\Contract\Demandes\ClotureDemandes;
use Kintai\Contract\Demandes\ClotureRefusee;
use Kintai\Contract\Demandes\Statut;

/**
 * Service du contrat (révision 6) : refuse une à une, par {@see MoteurDemandes::refuser()}, les demandes en attente d'un type
 * dont une donnée vaut une valeur. Le moteur reste le seul point d'écriture ; les droits de l'acteur sont vérifiés sur toutes
 * les demandes avant la première clôture (`actions()` revérifie le droit d'approbation et le refus délégué).
 */
final class ClotureDemandesNoyau implements ClotureDemandes
{
    public function __construct(private readonly MoteurDemandes $moteur, private readonly TypesDeDemande $types) {}

    public function clore(int $acteurId, string $typeId, string $cleDonnee, int|string $valeur, ?int $sauf = null, ?string $commentaire = null): int
    {
        $acteur = tenant() === null ? null : User::query()->actifs()->find($acteurId);

        if ($acteur === null) {
            throw new ClotureRefusee('Acteur inconnu ou inactif.', true);
        }

        if ($cleDonnee === '') {
            throw new ClotureRefusee('Clé de donnée manquante.');
        }

        if ($this->types->trouver($typeId) === null) {
            throw new ClotureRefusee('Type de demande indisponible.');
        }

        $cibles = Demande::query()
            ->where('type', $typeId)
            ->where('statut', Statut::EnAttente->value)
            ->when($sauf !== null, fn ($q) => $q->whereKeyNot($sauf))
            ->orderBy('id')
            ->get()
            ->filter(function (Demande $demande) use ($cleDonnee, $valeur): bool {
                $donnee = $demande->donnees[$cleDonnee] ?? null;

                return is_scalar($donnee) && (string) $donnee === (string) $valeur;
            });

        foreach ($cibles as $demande) {
            if (! in_array('refuser', $this->moteur->actions($acteur, $demande), true)) {
                throw new ClotureRefusee('Refus non autorisé.', true);
            }
        }

        $clos = 0;

        foreach ($cibles as $demande) {
            try {
                $this->moteur->refuser($acteur, $demande->id, $commentaire);
                $clos++;
            } catch (TransitionInvalide) {
                // Décidée entre-temps (annulée, approuvée) : plus rien à clore.
                continue;
            } catch (AuthorizationException) {
                throw new ClotureRefusee('Refus non autorisé.', true);
            }
        }

        return $clos;
    }
}
