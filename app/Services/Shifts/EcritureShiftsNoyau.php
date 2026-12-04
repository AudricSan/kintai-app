<?php

declare(strict_types=1);

namespace App\Services\Shifts;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Shifts\EcritureRefusee;
use Kintai\Contract\Shifts\EcritureShifts;

/**
 * Service du contrat (révision 4) : écriture de shifts par un bundle. Il ne fait que déléguer à {@see ShiftWriter}
 * (droits, chevauchement, absences, journal, webhook, événement `ShiftEnregistre`) après avoir relu l'acteur et le
 * shift par identifiant dans l'organisation courante, et traduit les exceptions du noyau en {@see EcritureRefusee}.
 * Un nouveau ShiftWriter par opération (ses avertissements sont propres à l'instance).
 */
final class EcritureShiftsNoyau implements EcritureShifts
{
    public function creer(int $acteurId, array $donnees): int
    {
        $acteur = $this->acteur($acteurId);

        return $this->proteger(fn (): int => app(ShiftWriter::class)->create($acteur, $donnees)->id);
    }

    public function modifier(int $acteurId, int $shiftId, array $donnees): void
    {
        $acteur = $this->acteur($acteurId);

        $this->proteger(function () use ($acteur, $shiftId, $donnees): void {
            $shift = Shift::query()->with('store')->findOrFail($shiftId);
            $actuel = [
                'store_id' => $shift->store_id,
                'user_id' => $shift->user_id,
                'date' => $shift->date_locale,
                'heure_debut' => $shift->debutLocal()->format('H:i'),
                'heure_fin' => $shift->finLocal()->format('H:i'),
                'shift_type_id' => $shift->shift_type_id,
                'pause_minutes' => $shift->pause_minutes,
                'notes' => $shift->notes,
            ];

            $fusion = [...$actuel, ...array_intersect_key($donnees, $actuel)];

            // Comme le formulaire du noyau : changer de type sans fournir de pause reprend la pause par défaut du nouveau type
            // (ShiftWriter la lit quand `pause_minutes` est nul).
            if (array_key_exists('shift_type_id', $donnees) && ! array_key_exists('pause_minutes', $donnees) && $donnees['shift_type_id'] !== $shift->shift_type_id) {
                $fusion['pause_minutes'] = null;
            }

            app(ShiftWriter::class)->update($acteur, $shift, $fusion);
        });
    }

    public function reassigner(int $acteurId, int $shiftId, int $utilisateurId): void
    {
        $this->modifier($acteurId, $shiftId, ['user_id' => $utilisateurId]);
    }

    public function echanger(int $acteurId, int $shiftIdA, int $shiftIdB): void
    {
        $acteur = $this->acteur($acteurId);

        $this->proteger(function () use ($acteur, $shiftIdA, $shiftIdB): void {
            app(ShiftWriter::class)->echanger($acteur, $shiftIdA, $shiftIdB);
        });
    }

    public function supprimer(int $acteurId, int $shiftId): void
    {
        $acteur = $this->acteur($acteurId);

        $this->proteger(function () use ($acteur, $shiftId): void {
            app(ShiftWriter::class)->delete($acteur, Shift::query()->findOrFail($shiftId));
        });
    }

    /** L'acteur est un utilisateur actif de l'organisation courante (base de l'organisation : jamais celui d'une autre). */
    private function acteur(int $acteurId): User
    {
        $acteur = tenant() === null ? null : User::query()->actifs()->find($acteurId);

        return $acteur ?? throw new EcritureRefusee('Acteur inconnu ou inactif.', [], true);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $ecriture
     * @return T
     *
     * @throws EcritureRefusee
     */
    private function proteger(callable $ecriture): mixed
    {
        try {
            return $ecriture();
        } catch (AuthorizationException) {
            throw new EcritureRefusee('Écriture non autorisée.', [], true);
        } catch (ModelNotFoundException) {
            throw new EcritureRefusee('Shift introuvable.', ['shift' => 'Shift introuvable.']);
        } catch (ValidationException $e) {
            $erreurs = [];

            foreach ($e->errors() as $champ => $messages) {
                $erreurs[$champ] = (string) ($messages[0] ?? '');
            }

            throw new EcritureRefusee((string) ($erreurs[array_key_first($erreurs)] ?? $e->getMessage()), $erreurs);
        }
    }
}
