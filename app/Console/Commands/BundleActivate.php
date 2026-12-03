<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Organization;
use App\Plugins\BundleActivator;
use App\Plugins\BundleIndisponible;
use Illuminate\Console\Command;
use Throwable;

/** Active un bundle pour une organisation (identifiée par son slug). */
class BundleActivate extends Command
{
    protected $signature = 'kintai:bundles:activate {bundle : slug du bundle} {organisation : slug de l\'organisation}';

    protected $description = 'Active un bundle pour une organisation';

    public function handle(BundleActivator $activateur): int
    {
        $organisation = Organization::query()->where('slug', (string) $this->argument('organisation'))->first();

        if ($organisation === null) {
            $this->error('Organisation introuvable.');

            return self::FAILURE;
        }

        try {
            $activateur->activer($organisation, (string) $this->argument('bundle'));
        } catch (BundleIndisponible $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error("Activation impossible : {$e->getMessage()}");

            return self::FAILURE;
        } finally {
            tenancy()->end();
        }

        $this->info("Bundle « {$this->argument('bundle')} » activé pour {$organisation->slug}.");

        return self::SUCCESS;
    }
}
