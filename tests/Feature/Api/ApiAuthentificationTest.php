<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Auth\Permissions;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppelleApi;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Jetons de l'API : format, hachage, expiration, compte désactivé, isolation entre organisations. */
final class ApiAuthentificationTest extends TenancyTestCase
{
    use AppelleApi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerApi();
    }

    public function test_sans_jeton_ou_avec_un_jeton_invalide_la_reponse_est_401_json(): void
    {
        $this->getJson('/api/v1/moi')->assertUnauthorized();
        $this->getJson('/api/v1/moi', ['Authorization' => 'Bearer kt_1.'.str_repeat('a', 40)])->assertUnauthorized();
        $this->getJson('/api/v1/moi', ['Authorization' => 'Bearer n-importe-quoi'])->assertUnauthorized();
    }

    public function test_un_jeton_valide_identifie_son_utilisateur_et_ses_droits(): void
    {
        $user = $this->dans(fn () => $this->donnerRole(User::factory()->create(['nom' => 'Alice']), 'owner'));
        $jeton = $this->jetonPour($user);

        $this->getJson('/api/v1/moi', $this->entete($jeton))
            ->assertOk()
            ->assertJsonPath('data.nom', 'Alice')
            ->assertJson(['data' => ['permissions' => ['admin.api' => 'global']]])
            ->assertJsonPath('data.jeton.lecture_seule', false);
    }

    public function test_le_jeton_n_est_stocke_que_haché(): void
    {
        $user = $this->dans(fn () => User::factory()->create());
        $jeton = $this->jetonPour($user);

        $stocke = $this->dans(fn () => ApiToken::query()->firstOrFail()->makeVisible('token_hash')->token_hash);

        $this->assertSame(hash('sha256', $jeton), $stocke);
        $this->assertStringNotContainsString($jeton, $stocke);
    }

    public function test_un_jeton_expire_est_refuse(): void
    {
        $user = $this->dans(fn () => User::factory()->create());
        $jeton = $this->jetonPour($user, expireLe: now()->subMinute());

        $this->getJson('/api/v1/moi', $this->entete($jeton))->assertUnauthorized();
    }

    public function test_un_compte_desactive_perd_l_acces_immediatement(): void
    {
        $user = $this->dans(fn () => User::factory()->create());
        $jeton = $this->jetonPour($user);
        $this->getJson('/api/v1/moi', $this->entete($jeton))->assertOk();

        $this->dans(fn () => $user->forceFill(['actif' => false])->save());

        $this->getJson('/api/v1/moi', $this->entete($jeton))->assertUnauthorized();
    }

    public function test_un_secret_modifie_est_refuse(): void
    {
        $user = $this->dans(fn () => User::factory()->create());
        $jeton = $this->jetonPour($user);
        $faux = substr($jeton, 0, -1).(str_ends_with($jeton, 'a') ? 'b' : 'a');

        $this->getJson('/api/v1/moi', $this->entete($faux))->assertUnauthorized();
    }

    public function test_un_jeton_d_une_organisation_ne_marche_pas_sur_une_autre(): void
    {
        config(['kintai.mode' => 'saas']);
        $this->organisation('beta', 'beta.example.test');
        $user = $this->dans(fn () => User::factory()->create());
        $jeton = $this->jetonPour($user);

        $this->getJson('http://alpha.example.test/api/v1/moi', $this->entete($jeton))->assertOk();
        $this->getJson('http://beta.example.test/api/v1/moi', $this->entete($jeton))->assertUnauthorized();
    }

    public function test_les_droits_sont_relus_a_chaque_requete(): void
    {
        $user = $this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner'));
        $jeton = $this->jetonPour($user);
        $this->getJson('/api/v1/magasins', $this->entete($jeton))->assertOk();

        $this->dans(function () use ($user): void {
            DB::table('role_assignments')->where('user_id', $user->id)->delete();
            Permissions::flush();
        });

        $this->getJson('/api/v1/magasins', $this->entete($jeton))->assertForbidden();
    }
}
