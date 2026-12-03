<?php

declare(strict_types=1);

namespace Tests\Feature\Activite;

use App\Activite\Actions;
use App\Models\ActivityLog;
use App\Models\Store;
use App\Models\User;
use Tests\Concerns\AppelleApi;
use Tests\Feature\Tenancy\TenancyTestCase;

/** GET /api/v1/activity : rôle global exigé (un rôle limité à un magasin est refusé), filtres, pagination. */
final class JournalActiviteApiTest extends TenancyTestCase
{
    use AppelleApi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerApi();
    }

    private function ligne(string $action, ?User $user = null, string $date = '2027-01-01 08:00:00'): void
    {
        $this->dans(fn () => ActivityLog::query()->create(['user_id' => $user?->id, 'action' => $action, 'created_at' => $date]));
    }

    private function proprietaire(): User
    {
        return $this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner'));
    }

    public function test_l_api_exige_le_role_global(): void
    {
        $this->ligne(Actions::CONNEXION);

        $limite = $this->dans(fn () => $this->avecDroits(User::factory()->create(), ['admin.activity'], Store::factory()->create()));
        $employe = $this->dans(fn () => $this->donnerRole(User::factory()->create(), 'employee'));

        $this->getJson('/api/v1/activity', ['Host' => 'alpha.example.test'])->assertUnauthorized();

        foreach ([$limite, $employe] as $interdit) {
            $this->getJson('/api/v1/activity', $this->entete($this->jetonPour($interdit)))->assertForbidden();
        }

        $this->getJson('/api/v1/activity', $this->entete($this->jetonPour($this->proprietaire())))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.action', Actions::CONNEXION);
    }

    public function test_l_api_filtre_et_pagine(): void
    {
        $proprietaire = $this->proprietaire();
        $this->ligne(Actions::CONNEXION, $proprietaire, '2027-01-01 08:00:00');
        $this->ligne(Actions::SHIFT_CREE, $proprietaire, '2027-02-01 08:00:00');
        $this->ligne(Actions::SHIFT_CREE, null, '2027-03-01 08:00:00');
        $entete = $this->entete($this->jetonPour($proprietaire));

        $this->getJson('/api/v1/activity?action=shift.created', $entete)->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/activity?user_id='.$proprietaire->id, $entete)->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/activity?du=2027-02-01&au=2027-02-28', $entete)->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/activity?limit=1&page=2', $entete)->assertJsonPath('meta.pages', 3)->assertJsonPath('data.0.action', Actions::SHIFT_CREE);
    }

    public function test_le_journal_d_une_autre_organisation_reste_invisible(): void
    {
        config(['kintai.mode' => 'saas']);
        $beta = $this->organisation('beta', 'beta.example.test');
        $this->dans(fn () => ActivityLog::query()->create(['action' => 'x.beta', 'created_at' => now()]), $beta);

        $this->getJson('http://alpha.example.test/api/v1/activity', $this->entete($this->jetonPour($this->proprietaire())))->assertJsonPath('meta.total', 0);
    }
}
