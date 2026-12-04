<?php

declare(strict_types=1);

namespace App\Demandes;

use App\Demandes\Events\DemandeChangee;
use App\Models\Demande;
use App\Models\User;
use App\Notifications\Notificateur;
use App\Notifications\TypeNotification;
use Illuminate\Support\Facades\Log;
use Kintai\Contract\Demandes\DestinatairesSupplementaires;
use Kintai\Contract\Demandes\RefusDelegue;
use Kintai\Contract\Demandes\Statut;
use Throwable;

/**
 * Notifications du cycle de vie d'une demande (après validation de la transaction) :
 *  - soumise : les approbateurs du magasin (jamais le demandeur) ;
 *  - approuvée ou refusée : le demandeur ;
 *  - annulée : les approbateurs si le demandeur annule une demande soumise ou approuvée, le demandeur si un tiers révoque.
 * Un type qui implémente `DestinatairesSupplementaires` (révision 4) fait aussi notifier d'autres utilisateurs (type « demande qui me concerne »),
 * hors demandeur, acteur et destinataires déjà notifiés. Un brouillon (création, abandon) ne notifie personne. Une panne d'envoi pour un destinataire est journalisée et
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
        $deja = [$demande->user_id];

        if ($evenement->acteurId !== null) {
            $deja[] = $evenement->acteurId;
        }

        if ($nouveau === Statut::EnAttente) {
            $deja = [...$deja, ...$this->aux($this->moteur->approbateurs($demande), TypeNotification::DemandeATraiter, 'notifications.msg.to_handle', $params, $chemin)];
        } elseif ($nouveau === Statut::Approuvee || $nouveau === Statut::Refusee) {
            $this->aux([$demande->demandeur], TypeNotification::DemandeDecidee, $nouveau === Statut::Approuvee ? 'notifications.msg.approved' : 'notifications.msg.refused', $params, $chemin);
        } elseif ($nouveau === Statut::Annulee && $ancien !== Statut::Brouillon) {
            if ($evenement->acteurId === $demande->user_id) {
                $deja = [...$deja, ...$this->aux($this->moteur->approbateurs($demande), TypeNotification::DemandeAnnulee, 'notifications.msg.cancelled_by_requester', $params, $chemin)];
            } else {
                $this->aux([$demande->demandeur], TypeNotification::DemandeAnnulee, 'notifications.msg.cancelled_by_approver', $params, $chemin);
            }
        }

        if ($type instanceof DestinatairesSupplementaires && $nouveau !== Statut::Brouillon && ! ($nouveau === Statut::Annulee && $ancien === Statut::Brouillon)) {
            $this->supplementaires($type, $demande, $nouveau, $deja, $params);
        }
    }

    /**
     * Destinataires désignés par le type : écartés s'ils sont déjà notifiés ou inactifs. Le lien mène à la demande
     * seulement si le type leur en donne la vue (refus délégué), sinon à leurs notifications.
     *
     * @param  list<int>  $deja
     * @param  array<string, mixed>  $params
     */
    private function supplementaires(DestinatairesSupplementaires $type, Demande $demande, Statut $nouveau, array $deja, array $params): void
    {
        try {
            $ids = array_values(array_diff(array_unique(array_map('intval', $type->destinatairesSupplementaires($demande->vue(), $nouveau))), $deja));
        } catch (Throwable $e) {
            Log::warning("Destinataires supplémentaires de la demande {$demande->id} ignorés : {$e->getMessage()}");

            return;
        }

        foreach (User::query()->actifs()->whereIn('id', $ids)->get() as $destinataire) {
            $voit = $type instanceof RefusDelegue && $type->peutRefuser($demande->vue(), $destinataire->id);
            $chemin = $voit ? route('demandes.show', $demande->id, false) : route('notifications.index', [], false);

            $this->aux([$destinataire], TypeNotification::DemandeConcernee, 'notifications.msg.concerned', [...$params, 'statut_cle' => 'requests.status.'.$nouveau->value], $chemin);
        }
    }

    /**
     * @param  iterable<User>  $destinataires
     * @param  array<string, mixed>  $params
     * @return list<int> identifiants visés (envoyé ou non : ne pas relancer le même destinataire)
     */
    private function aux(iterable $destinataires, TypeNotification $type, string $titre, array $params, string $chemin): array
    {
        $ids = [];

        foreach ($destinataires as $destinataire) {
            $ids[] = $destinataire->id;

            try {
                $this->notificateur->envoyer($destinataire, $type, $titre, $params, $chemin);
            } catch (Throwable $e) {
                Log::warning("Notification {$type->value} non envoyée à l'utilisateur {$destinataire->id} : {$e->getMessage()}");
            }
        }

        return $ids;
    }
}
