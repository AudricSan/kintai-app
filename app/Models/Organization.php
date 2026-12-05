<?php

declare(strict_types=1);

namespace App\Models;

use LogicException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Models\Tenant;

/**
 * Une organisation = un tenant = une base de données.
 * La création de l'enregistrement crée la base et lance les migrations tenant
 * (voir App\Providers\TenancyServiceProvider).
 *
 * @property string $id
 * @property string $nom
 * @property string $slug
 * @property string|null $domaine
 * @property string $statut
 * @property string|null $email_support Coordonnée de support (colonne JSON `data`)
 * @property string|null $url_publique Adresse du site public (colonne JSON `data`)
 */
class Organization extends Tenant implements TenantWithDatabase
{
    use HasDatabase;

    public const STATUT_ACTIVE = 'active';

    public const STATUT_SUSPENDED = 'suspended';

    protected $table = 'organizations';

    /** @var array<string, mixed> */
    protected $attributes = [
        'statut' => self::STATUT_ACTIVE,
    ];

    protected static function booted(): void
    {
        // Mode auto-hébergé : une seule organisation autorisée.
        static::creating(function (self $organization): void {
            if (config('kintai.mode') === 'selfhosted' && static::query()->exists()) {
                throw new LogicException("Le mode auto-hébergé n'autorise qu'une seule organisation.");
            }
        });
    }

    /**
     * Colonnes réelles de la table ; le reste va dans la colonne JSON `data`.
     *
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return ['id', 'nom', 'slug', 'domaine', 'statut', 'created_at', 'updated_at', 'data'];
    }

    public function isActive(): bool
    {
        return $this->statut === self::STATUT_ACTIVE;
    }

    /** Les domaines sont insensibles à la casse : on les stocke en minuscules. */
    public function setDomaineAttribute(?string $value): void
    {
        $this->attributes['domaine'] = $value === null || $value === '' ? null : strtolower($value);
    }
}
