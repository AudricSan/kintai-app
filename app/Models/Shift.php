<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Shift d'un employé dans un magasin. Les instants sont stockés en UTC ; `date_locale` est le jour du
 * DÉBUT dans le fuseau du magasin. Les colonnes *_utc ne se lisent et ne s'écrivent qu'ici et dans
 * ShiftTimeResolver (garde-fou : ColonnesUtcTest). On les lit en UTC explicitement, quel que soit
 * `app.timezone`.
 *
 * @property int $id
 * @property int $store_id
 * @property int $user_id
 * @property int|null $shift_type_id
 * @property string $date_locale Y-m-d
 * @property int $pause_minutes
 * @property int $duree_minutes Durée nette, pause déduite
 * @property string|null $notes
 * @property int|null $taux_ajuste Taux horaire plat imposé pour le coût (null = taux de l'employé)
 * @property int|null $minutes_ajustees Minutes payées imposées pour le coût (null = durée nette)
 * @property int|null $created_by
 * @property string|null $deleted_at
 */
#[Fillable(['store_id', 'user_id', 'shift_type_id', 'pause_minutes', 'duree_minutes', 'notes', 'created_by'])]
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory, SoftDeletes;

    private const FORMAT_SQL = 'Y-m-d H:i:s';

    /** Ajustements du coût : jamais sérialisés avec le modèle (le coût ne sort que par CoutShift, sous `salaries.view`). */
    protected $hidden = ['taux_ajuste', 'minutes_ajustees'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pause_minutes' => 'integer', 'duree_minutes' => 'integer', 'taux_ajuste' => 'integer', 'minutes_ajustees' => 'integer'];
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function employe(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<ShiftType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ShiftType::class, 'shift_type_id');
    }

    /**
     * Pose l'horaire résolu par ShiftTimeResolver.
     *
     * @param  array{debut_utc: CarbonImmutable, fin_utc: CarbonImmutable, date_locale: string}  $horaire
     */
    public function definirHoraire(array $horaire): void
    {
        $this->attributes['debut_utc'] = $horaire['debut_utc']->utc()->format(self::FORMAT_SQL);
        $this->attributes['fin_utc'] = $horaire['fin_utc']->utc()->format(self::FORMAT_SQL);
        $this->attributes['date_locale'] = $horaire['date_locale'];
    }

    public function debutUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->attributes['debut_utc'], 'UTC');
    }

    public function finUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->attributes['fin_utc'], 'UTC');
    }

    /** Début dans le fuseau du magasin (affichage). */
    public function debutLocal(): CarbonImmutable
    {
        return $this->debutUtc()->setTimezone($this->store->fuseau);
    }

    /** Fin dans le fuseau du magasin (affichage). */
    public function finLocal(): CarbonImmutable
    {
        return $this->finUtc()->setTimezone($this->store->fuseau);
    }

    /**
     * Shifts qui chevauchent l'intervalle (strict : fin = début n'est pas un chevauchement).
     *
     * @param  Builder<Shift>  $query
     */
    #[Scope]
    protected function chevauchant(Builder $query, CarbonInterface $debut, CarbonInterface $fin): void
    {
        // Existant : début avant la fin demandée ET fin après le début demandé.
        $query->where('debut_utc', '<', self::enUtc($fin))->where('fin_utc', '>', self::enUtc($debut));
    }

    /**
     * Tri chronologique : jour local puis début réel.
     *
     * @param  Builder<Shift>  $query
     */
    #[Scope]
    protected function ordonnes(Builder $query): void
    {
        $query->orderBy('date_locale')->orderBy('debut_utc')->orderBy('id');
    }

    /**
     * Shifts pas encore terminés (à venir ou en cours).
     *
     * @param  Builder<Shift>  $query
     */
    #[Scope]
    protected function aVenir(Builder $query): void
    {
        $query->where('fin_utc', '>', self::enUtc(CarbonImmutable::now()));
    }

    private static function enUtc(CarbonInterface $instant): string
    {
        return CarbonImmutable::instance($instant)->utc()->format(self::FORMAT_SQL);
    }
}
