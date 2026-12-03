<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Api\JetonsApi;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Aides de test de l'API : une organisation en auto-hébergé, des données créées DANS son contexte, puis des requêtes
 * sans tenant initialisé (le vrai middleware ResolveOrganization résout l'organisation, comme en production).
 * À utiliser avec TenancyTestCase, en appelant preparerApi() dans setUp().
 */
trait AppelleApi
{
    use DonneRoles;
    use GereRoles;

    protected Organization $alpha;

    protected function preparerApi(): void
    {
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        config(['kintai.mode' => 'selfhosted']);
    }

    /**
     * Exécute dans la base de l'organisation (données, assertions).
     *
     * @template T
     *
     * @param  callable(): T  $f
     * @return T
     */
    protected function dans(callable $f, ?Organization $organisation = null): mixed
    {
        return ($organisation ?? $this->alpha)->run($f);
    }

    /** Jeton en clair pour l'utilisateur (créé dans le contexte de l'organisation). */
    protected function jetonPour(User $utilisateur, bool $lectureSeule = false, ?CarbonInterface $expireLe = null, ?Organization $organisation = null): string
    {
        return $this->dans(fn (): string => app(JetonsApi::class)->creer($utilisateur, 'test', $lectureSeule, $expireLe)['clair'], $organisation);
    }

    /** @return array<string, string> */
    protected function entete(string $jeton): array
    {
        return ['Authorization' => 'Bearer '.$jeton, 'Accept' => 'application/json'];
    }
}
