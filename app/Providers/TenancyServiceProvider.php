<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\EspaceCentral;
use App\Http\Middleware\ResolveOrganization;
use App\Onboarding\ReglagesMail;
use App\Tenancy\IsolationGuard;
use App\Tenancy\RequiresTenant;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;

/**
 * Branche les événements de stancl/tenancy : création et migration de la
 * base d'une organisation, suppression de sa base, bascule de contexte.
 */
class TenancyServiceProvider extends ServiceProvider
{
    /**
     * @return array<class-string, list<mixed>>
     */
    public function events(): array
    {
        return [
            Events\TenantCreated::class => [
                JobPipeline::make([
                    Jobs\CreateDatabase::class,
                    Jobs\MigrateDatabase::class,
                ])->send(function (Events\TenantCreated $event) {
                    return $event->tenant;
                })->shouldBeQueued(false),
            ],
            Events\TenantDeleted::class => [
                JobPipeline::make([
                    Jobs\DeleteDatabase::class,
                ])->send(function (Events\TenantDeleted $event) {
                    return $event->tenant;
                })->shouldBeQueued(false),
            ],
            // Après BootstrapTenancy : les réglages mail se lisent dans la base de l'organisation.
            Events\TenancyInitialized::class => [
                Listeners\BootstrapTenancy::class,
                [ReglagesMail::class, 'appliquer'],
            ],
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
                [ReglagesMail::class, 'restaurer'],
            ],
        ];
    }

    public function register(): void
    {
        // Singleton : il garde la configuration mail d'origine le temps qu'une organisation est initialisée.
        $this->app->singleton(ReglagesMail::class);
    }

    public function boot(): void
    {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof JobPipeline) {
                    $listener = $listener->toListener();
                }

                Event::listen($event, $listener);
            }
        }

        // Refuse de démarrer avec une configuration qui mélangerait les données des organisations.
        IsolationGuard::verifier();

        // Un job marqué RequiresTenant doit être envoyé dans le contexte d'une organisation. Piège classique :
        // `$organisation->run(fn () => Job::dispatch())` renvoie le dispatch, qui part à sa destruction,
        // donc après la fin du tenant. L'envoi échoue plutôt que de créer un job sans tenant_id.
        $this->app->make('queue')->createPayloadUsing(function (string $connexion, ?string $file, array $payload): array {
            // À ce stade, commandName est l'objet job (sérialisé plus tard) ; un nom de classe est aussi toléré.
            $commande = $payload['data']['commandName'] ?? null;
            $classe = is_object($commande) ? $commande::class : (string) $commande;

            // Une notification en file voyage dans SendQueuedNotifications : c'est elle qui porte la marque RequiresTenant.
            $exigeTenant = is_subclass_of($classe, RequiresTenant::class)
                || ($commande instanceof SendQueuedNotifications && $commande->notification instanceof RequiresTenant);

            if ($exigeTenant && ! tenancy()->initialized) {
                throw new RuntimeException(
                    "Le job {$classe} exige une organisation : l'envoyer pendant qu'un tenant est initialisé "
                    .'(attention à ne pas renvoyer le dispatch depuis la closure de run()).'
                );
            }

            return [];
        });

        // L'initialisation du tenant doit passer avant les autres middlewares.
        $this->app[Kernel::class]->prependToMiddlewarePriority(ResolveOrganization::class);
        // Espace du super-admin (domaine central) : son cookie de session est posé avant StartSession.
        $this->app[Kernel::class]->prependToMiddlewarePriority(EspaceCentral::class);
    }
}
