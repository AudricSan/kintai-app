<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Alias d'import Excel : dans ce magasin, le nom lu dans la grille désigne cet employé.
 *
 * @property int $id
 * @property int $store_id
 * @property int $user_id
 * @property string $nom_excel
 * @property string $nom_normalise
 */
#[Fillable(['store_id', 'user_id', 'nom_excel', 'nom_normalise'])]
class ShiftImportAlias extends Model
{
    protected $table = 'shift_import_aliases';
}
