<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Organization;
use App\Plugins\BundleActivator;
use Illuminate\Console\Command;

/** Désactive un bundle pour une organisation : ses données restent, il n'apparaît plus. */
class BundleDeactivate extends Command
{
    protected $signature = 'kintai:bundles:deactivate {bundle : slug du bundle} {organisation : slug de l\'organisation}';

    protected $description = 'Désactive un bundle pour une organisation (les données sont conservées)';

    public function handle(BundleActivator $activateur): int
    {
        $organisation = Organization::query()->where('slug', (string) $this->argument('organisation'))->first();

        if ($organisation === null) {
            $this->error('Organisation introuvable.');

            return self::FAILURE;
        }

        try {
            $activateur->desactiver($organisation, (string) $this->argument('bundle'));
        } finally {
            tenancy()->end();
        }

        $this->info("Bundle « {$this->argument('bundle')} » désactivé pour {$organisation->slug}.");

        return self::SUCCESS;
    }
}
