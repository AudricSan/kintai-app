<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Rien à semer pour l'instant : les utilisateurs vivent dans la base de chaque organisation
     * (jamais dans la base centrale), et les organisations se créent par le code ou l'installateur.
     */
    public function run(): void
    {
        //
    }
}
