<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\ShiftWriter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Écrit les lignes valides d'un plan, une par une, uniquement par ShiftWriter (autorisation, chevauchement,
 * disponibilités et webhooks y sont gérés). Import partiel : l'erreur d'une ligne va au rapport sans arrêter les
 * autres, et rien n'est jamais supprimé.
 */
final class ShiftImporter
{
    public const REASON_ERROR = 'error';

    public const REASON_NOT_ALLOWED = 'not_allowed';

    /**
     * @param  list<PlannedRow>  $lignes
     *
     * @throws AuthorizationException si l'acteur ne peut créer aucun shift dans ce magasin
     */
    public function apply(User $acteur, Store $store, array $lignes): ImportReport
    {
        $crees = $reaffectes = $ignores = [];

        foreach ($lignes as $ligne) {
            if (! $ligne->writable()) {
                $ignores[] = ['shift' => $ligne->shift, 'reason' => $ligne->status, 'message' => null];

                continue;
            }

            // Une instance de writer par opération : ses avertissements sont propres à l'instance.
            $writer = app(ShiftWriter::class);

            try {
                if ($ligne->status === PlannedRow::REASSIGN) {
                    $this->reaffecter($writer, $acteur, $store, $ligne);
                    $reaffectes[] = $ligne->shift;
                } else {
                    $writer->create($acteur, [
                        'store_id' => $store->id,
                        'user_id' => $ligne->userId,
                        'date' => $ligne->shift->date,
                        'heure_debut' => $ligne->shift->debut,
                        'heure_fin' => $ligne->shift->fin,
                        'shift_type_id' => $ligne->shiftTypeId,
                    ], forcerDisponibilite: true);
                    $crees[] = $ligne->shift;
                }
            } catch (AuthorizationException $e) {
                // Le droit est le même pour tout le magasin : aucune écriture n'a eu lieu pour une création.
                if ($ligne->status !== PlannedRow::REASSIGN) {
                    throw $e;
                }
                $ignores[] = ['shift' => $ligne->shift, 'reason' => self::REASON_NOT_ALLOWED, 'message' => null];
            } catch (ValidationException $e) {
                $ignores[] = ['shift' => $ligne->shift, 'reason' => self::REASON_ERROR, 'message' => (string) collect($e->errors())->flatten()->first()];
            }
        }

        return new ImportReport($crees, $reaffectes, $ignores);
    }

    private function reaffecter(ShiftWriter $writer, User $acteur, Store $store, PlannedRow $ligne): void
    {
        // Seule la base fait foi : le shift est relu par identifiant et doit encore être dans ce magasin.
        $existant = Shift::query()->where('store_id', $store->id)->findOrFail($ligne->reassignShiftId);
        $existant->setRelation('store', $store);

        $writer->update($acteur, $existant, [
            'store_id' => $store->id,
            'user_id' => $ligne->userId,
            'date' => $existant->date_locale,
            'heure_debut' => $existant->debutLocal()->format('H:i'),
            'heure_fin' => $existant->finLocal()->format('H:i'),
            'shift_type_id' => $existant->shift_type_id,
            'pause_minutes' => $existant->pause_minutes,
            'notes' => $existant->notes,
        ], forcerDisponibilite: true);
    }
}
