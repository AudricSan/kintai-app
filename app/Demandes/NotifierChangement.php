<?php

declare(strict_types=1);

namespace App\Demandes;

use App\Demandes\Events\DemandeChangee;
use App\Models\Demande;
use App\Models\User;
use App\Notifications\Notificateur;
use App\Notifications\TypeNotification;
use Illuminate\Support\Facades\Log;
use Kintai\Contract\Demandes\Statut;
use Throwable;

/**
 * Notifications du cycle de vie d'une demande (après validation de la transaction) :
 *  - soumise : les approbateurs du magasin (jamais le demandeur) ;
 *  - approuvée ou refusée : le demandeur ;
 *  - annulée : les approbateurs si le demandeur annule une demande soumise ou approuvée, le demandeur si un tiers révoque.
 * Un brouillon (création, abandon) ne notifie personne. Une panne d'envoi pour un destinataire est journalisée et
 * n'empêche ni les autres envois ni, bien sûr, la décision déjà enregistrée.
 */
final class NotifierChangement
{
    public function __construct(
        private readonly MoteurDemandes $moteur,
        private readonly TypesDeDemande $types,
        private readonly Notificateur $notificateur,
    ) {}

    public function handle(DemandeChangee $evenement): void
    {
        $demande = Demande::query()->with('demandeur')->find($evenement->demandeId);
        $type = $demande === null ? null : $this->types->trouver($demande->type);

        if ($demande === null || $type === null) {
            return;
        }

        $acteur = $evenement->acteurId === null ? null : User::query()->find($evenement->acteurId);
        $chemin = route('demandes.show', $demande->id, false);
        $params = [
            'demandeur' => $demande->demandeur->nom,
            'acteur' => $acteur === null ? '' : $acteur->nom,
            'type_cle' => $type->libelle(),
            'demande' => $demande->id,
            'commentaire' => (string) ($demande->evenements()->reorder()->latest('id')->value('commentaire') ?? ''),
        ];

        $nouveau = $evenement->nouveau;
        $ancien = $evenement->ancien;

        if ($nouveau === Statut::EnAttente) {
            $this->aux($this->moteur->approbateurs($demande), TypeNotification::DemandeATraiter, 'notifications.msg.to_handle', $params, $chemin);
        } elseif ($nouveau === Statut::Approuvee || $nouveau === Statut::Refusee) {
            $this->aux([$demande->demandeur], TypeNotification::DemandeDecidee, $nouveau === Statut::Approuvee ? 'notifications.msg.approved' : 'notifications.msg.refused', $params, $chemin);
        } elseif ($nouveau === Statut::Annulee && $ancien !== Statut::Brouillon) {
            if ($evenement->acteurId === $demande->user_id) {
                $this->aux($this->moteur->approbateurs($demande), TypeNotification::DemandeAnnulee, 'notifications.msg.cancelled_by_requester', $params, $chemin);
            } else {
                $this->aux([$demande->demandeur], TypeNotification::DemandeAnnulee, 'notifications.msg.cancelled_by_approver', $params, $chemin);
            }
        }
    }

    /**
     * @param  iterable<User>  $destinataires
     * @param  array<string, mixed>  $params
     */
    private function aux(iterable $destinataires, TypeNotification $type, string $titre, array $params, string $chemin): void
    {
        foreach ($destinataires as $destinataire) {
            try {
                $this->notificateur->envoyer($destinataire, $type, $titre, $params, $chemin);
            } catch (Throwable $e) {
                Log::warning("Notification {$type->value} non envoyée à l'utilisateur {$destinataire->id} : {$e->getMessage()}");
            }
        }
    }
}
