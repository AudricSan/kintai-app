<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Store;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Webhooks\CibleWebhook;
use App\Webhooks\Resolveur;
use App\Webhooks\Webhooks;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\AppelleApi;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Webhooks sortants : signature, abonnements, échecs, protection SSRF, déclenchement par les écritures de shifts. */
final class WebhooksTest extends TenancyTestCase
{
    use AppelleApi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerApi();
    }

    /** @param  list<string>  $evenements */
    private function point(array $evenements = ['*'], bool $actif = true, string $url = 'https://hooks.example.test/kintai'): WebhookEndpoint
    {
        return $this->dans(fn () => WebhookEndpoint::query()->create([
            'nom' => 'Test', 'url' => $url, 'secret' => 'whsec_secret', 'evenements' => $evenements, 'actif' => $actif,
        ]));
    }

    public function test_la_livraison_est_signee_et_le_corps_est_celui_qui_a_ete_journalise(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $point = $this->point(['shift.created']);

        $this->dans(fn () => app(Webhooks::class)->emettre('shift.created', ['id' => 7]));

        Http::assertSent(function (Request $requete): bool {
            $horodatage = $requete->header('X-Kintai-Timestamp')[0];
            $attendue = 'sha256='.hash_hmac('sha256', $horodatage.'.'.$requete->body(), 'whsec_secret');

            return $requete->url() === 'https://hooks.example.test/kintai'
                && $requete->header('X-Kintai-Signature')[0] === $attendue
                && $requete->header('X-Kintai-Evenement')[0] === 'shift.created'
                && json_decode($requete->body(), true)['donnees'] === ['id' => 7];
        });

        $livraison = $this->dans(fn () => WebhookDelivery::query()->firstOrFail());
        $this->assertSame(WebhookDelivery::REUSSI, $livraison->statut);
        $this->assertSame(200, $livraison->code_http);
        $this->assertSame($point->id, $livraison->webhook_endpoint_id);
    }

    public function test_le_secret_est_chiffre_en_base(): void
    {
        $this->point();

        $brut = $this->dans(fn () => (string) DB::table('webhook_endpoints')->value('secret'));

        $this->assertStringNotContainsString('whsec_secret', $brut);
    }

    public function test_seuls_les_points_abonnes_et_actifs_recoivent_l_evenement(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $this->point(['shift.deleted']);
        $this->point(['*'], actif: false);

        $this->dans(fn () => app(Webhooks::class)->emettre('shift.created', ['id' => 1]));

        Http::assertNothingSent();
        $this->assertSame(0, $this->dans(fn () => WebhookDelivery::query()->count()));
    }

    public function test_une_reponse_en_erreur_marque_la_livraison_en_echec_sans_rien_casser(): void
    {
        Http::fake(['*' => Http::response('non', 500)]);
        $this->point();

        $this->dans(fn () => app(Webhooks::class)->emettre('shift.created', ['id' => 1]));

        $livraison = $this->dans(fn () => WebhookDelivery::query()->firstOrFail());
        $this->assertSame(WebhookDelivery::ECHEC, $livraison->statut);
        $this->assertSame(500, $livraison->code_http);
    }

    public function test_une_redirection_n_est_pas_suivie(): void
    {
        Http::fake(['hooks.example.test/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/interne'])]);
        $this->point();

        $this->dans(fn () => app(Webhooks::class)->emettre('shift.created', ['id' => 1]));

        Http::assertSentCount(1);
        $this->assertSame(WebhookDelivery::ECHEC, $this->dans(fn () => WebhookDelivery::query()->firstOrFail()->statut));
    }

    public function test_une_ecriture_de_shift_declenche_le_webhook(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $this->point(['shift.created']);
        $magasin = $this->dans(fn () => Store::factory()->create(['fuseau' => 'Europe/Paris']));
        $employe = $this->dans(function () use ($magasin): User {
            $u = User::factory()->create();
            DB::table('store_user')->insert(['store_id' => $magasin->id, 'user_id' => $u->id, 'actif' => true]);

            return $u;
        });
        $jeton = $this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner')));

        $this->postJson('/api/v1/shifts', [
            'store_id' => $magasin->id, 'user_id' => $employe->id, 'date' => '2027-06-14', 'heure_debut' => '09:00', 'heure_fin' => '17:00',
        ], $this->entete($jeton))->assertCreated();

        Http::assertSent(fn (Request $r): bool => json_decode($r->body(), true)['evenement'] === 'shift.created');
    }

    public function test_en_saas_https_et_adresses_publiques_seulement(): void
    {
        config(['kintai.mode' => 'saas']);
        $this->app->instance(Resolveur::class, new class extends Resolveur
        {
            public function adresses(string $hote): array
            {
                return match ($hote) {
                    'public.test' => ['93.184.216.34'],
                    'interne.test' => ['10.0.0.5'],
                    'melange.test' => ['93.184.216.34', '127.0.0.1'],
                    'meta.test' => ['169.254.169.254'],
                    'v6local.test' => ['fe80::1'],
                    'mappee.test' => ['::ffff:127.0.0.1'],
                    default => [],
                };
            }
        });
        $cible = $this->app->make(CibleWebhook::class);

        $this->assertNull($cible->erreur('https://public.test/hook'));
        $this->assertSame('webhooks.error_https', $cible->erreur('http://public.test/hook'));
        foreach (['interne.test', 'melange.test', 'meta.test', 'v6local.test', 'mappee.test', 'inconnu.test'] as $hote) {
            $this->assertSame('webhooks.error_private', $cible->erreur("https://{$hote}/x"), $hote);
        }
        $this->assertSame('webhooks.error_private', $cible->erreur('https://127.0.0.1/x'));
        $this->assertSame('webhooks.error_url', $cible->erreur('https://user:pass@public.test/x'));
        $this->assertSame('webhooks.error_url', $cible->erreur('pas une url'));
    }

    public function test_en_auto_heberge_le_reseau_local_est_autorise(): void
    {
        $cible = $this->app->make(CibleWebhook::class);

        $this->assertNull($cible->erreur('http://192.168.1.10:8080/hook'));
        $this->assertSame('webhooks.error_url', $cible->erreur('ftp://exemple.test/x'));
    }

    public function test_un_envoi_vers_une_adresse_devenue_privee_est_refuse(): void
    {
        config(['kintai.mode' => 'saas']);
        $this->app->instance(Resolveur::class, new class extends Resolveur
        {
            public function adresses(string $hote): array
            {
                return ['10.0.0.5'];
            }
        });
        Http::fake();
        $this->point(url: 'https://rebind.test/x');

        $this->dans(fn () => app(Webhooks::class)->emettre('shift.created', ['id' => 1]));

        Http::assertNothingSent();
        $this->assertSame(WebhookDelivery::ECHEC, $this->dans(fn () => WebhookDelivery::query()->firstOrFail()->statut));
    }
}
