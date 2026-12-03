<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Super-administrateur de la plateforme SaaS (table centrale). Toujours lu dans la base centrale, même si
 * une organisation est initialisée. Aucun rapport avec {@see User}, qui est propre à une organisation.
 *
 * @property int $id
 * @property string $nom
 * @property string $email
 * @property bool $actif
 */
#[Fillable(['nom', 'email', 'password', 'actif'])]
#[Hidden(['password', 'remember_token'])]
class SuperAdmin extends Authenticatable
{
    use CentralConnection;

    protected $table = 'super_admins';

    /** @var array<string, mixed> */
    protected $attributes = ['actif' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['password' => 'hashed', 'actif' => 'boolean'];
    }
}
