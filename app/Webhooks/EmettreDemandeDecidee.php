<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Demandes\Events\DemandeChangee;
use App\Models\Demande;
use Kintai\Contract\Demandes\Statut;

/** Webhook `demande.decided` : une demande vient d'être approuvée ou refusée (après validation de la transaction). */
final class EmettreDemandeDecidee
{
    public function __construct(private readonly Webhooks $webhooks) {}

    public function handle(DemandeChangee $evenement): void
    {
        if (! in_array($evenement->nouveau, [Statut::Approuvee, Statut::Refusee], true)) {
            return;
        }

        $demande = Demande::query()->find($evenement->demandeId);

        if ($demande === null) {
            return;
        }

        $this->webhooks->emettre('demande.decided', [
            'id' => $demande->id,
            'type' => $demande->type,
            'user_id' => $demande->user_id,
            'store_id' => $demande->store_id,
            'statut' => $demande->statut->value,
            'decide_par' => $demande->decide_par,
            'commentaire_decision' => $demande->commentaire_decision,
        ]);
    }
}
