<?php

declare(strict_types=1);

namespace Tests\Feature\Maj;

use App\Maj\Release;
use App\Maj\SourceReleases;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Détection de version via l'API des releases GitHub (faké) : jamais de réseau réel. */
final class SourceReleasesTest extends TestCase
{
    private const API = 'https://api.github.com/repos/acme/kintai/releases';

    protected function setUp(): void
    {
        parent::setUp();

        config(['kintai.version' => '1.0.0', 'kintai.maj.depot' => 'acme/kintai', 'kintai.maj.url' => '', 'kintai.maj.prereleases' => false]);
    }

    /**
     * @param  array<string, mixed>  $en_plus
     * @return array<string, mixed>
     */
    private function release(string $tag, array $en_plus = [], bool $avecAssets = true): array
    {
        $version = ltrim($tag, 'v');

        return array_merge([
            'tag_name' => $tag,
            'draft' => false,
            'prerelease' => false,
            'body' => "Notes de {$tag}",
            'published_at' => '2026-12-01T10:00:00Z',
            'assets' => $avecAssets ? [
                ['name' => Release::nomArchive($version), 'browser_download_url' => "https://github.com/acme/kintai/releases/download/{$tag}/".Release::nomArchive($version)],
                ['name' => Release::nomSignature($version), 'browser_download_url' => "https://github.com/acme/kintai/releases/download/{$tag}/".Release::nomSignature($version)],
            ] : [],
        ], $en_plus);
    }

    /** @param  list<array<string, mixed>>  $releases */
    private function serveur(array $releases, int $statut = 200): void
    {
        Http::swap(new Factory);
        Http::fake([self::API => Http::response($releases, $statut)]);
    }

    public function test_la_plus_haute_version_est_retenue_et_decrite(): void
    {
        $this->serveur([$this->release('v1.1.0'), $this->release('v1.10.0'), $this->release('v1.2.0')]);

        $release = (new SourceReleases)->derniere();

        $this->assertNotNull($release);
        $this->assertSame('1.10.0', $release->version);
        $this->assertSame('v1.10.0', $release->tag);
        $this->assertSame('Notes de v1.10.0', $release->notes);
        $this->assertSame('https://github.com/acme/kintai/releases/download/v1.10.0/kintai-1.10.0.zip', $release->urlArchive);
        $this->assertSame('https://github.com/acme/kintai/releases/download/v1.10.0/kintai-1.10.0.zip.sig', $release->urlSignature);
        Http::assertSent(fn (Request $requete): bool => $requete->url() === self::API && $requete->method() === 'GET');
    }

    public function test_disponible_exige_une_version_strictement_plus_recente(): void
    {
        $source = new SourceReleases;

        $this->serveur([$this->release('v1.0.0')]);
        $memeVersion = $source->disponible();
        $this->assertNull($memeVersion);

        $this->serveur([$this->release('v0.9.0')]);
        $plusAncienne = $source->disponible();
        $this->assertNull($plusAncienne);

        $this->serveur([$this->release('v1.0.1')]);
        $plusRecente = $source->disponible();
        $this->assertSame('1.0.1', $plusRecente?->version);
    }

    public function test_brouillons_et_preversions_sont_ignores_sauf_reglage(): void
    {
        $this->serveur([$this->release('v2.0.0', ['draft' => true]), $this->release('v1.5.0-beta.1', ['prerelease' => true]), $this->release('v1.1.0')]);

        $source = new SourceReleases;
        $stable = $source->derniere();
        $this->assertSame('1.1.0', $stable?->version);

        config(['kintai.maj.prereleases' => true]);
        $avecPreversions = $source->derniere();
        $this->assertSame('1.5.0-beta.1', $avecPreversions?->version);
    }

    public function test_une_release_sans_les_deux_assets_ou_sans_https_est_ignoree(): void
    {
        $sansSignature = $this->release('v1.3.0');
        $sansSignature['assets'] = [$sansSignature['assets'][0]];
        $enClair = $this->release('v1.4.0');
        $enClair['assets'][0]['browser_download_url'] = 'http://github.com/x/kintai-1.4.0.zip';

        $this->serveur([$sansSignature, $enClair, $this->release('v1.5.0', [], avecAssets: false), $this->release('v1.1.0')]);

        $this->assertSame('1.1.0', (new SourceReleases)->derniere()?->version);
    }

    public function test_les_tags_non_semver_sont_ignores(): void
    {
        $this->serveur([$this->release('nightly'), $this->release('v1.2'), $this->release('v1.1.0')]);

        $this->assertSame('1.1.0', (new SourceReleases)->derniere()?->version);
    }

    public function test_une_panne_ou_une_reponse_illisible_donne_null_sans_exception(): void
    {
        $this->serveur([], 500);
        $this->assertNull((new SourceReleases)->derniere());

        Http::swap(new Factory);
        Http::fake([self::API => Http::response('pas du json', 200)]);
        $this->assertNull((new SourceReleases)->derniere());

        Http::swap(new Factory);
        Http::fake([self::API => fn () => throw new ConnectionException('réseau coupé')]);
        $this->assertNull((new SourceReleases)->derniere());
    }

    public function test_l_url_est_configurable_et_exige_https(): void
    {
        config(['kintai.maj.url' => 'https://miroir.example.test/releases.json']);
        Http::fake(['https://miroir.example.test/releases.json' => Http::response([$this->release('v1.1.0')])]);

        $this->assertSame('1.1.0', (new SourceReleases)->derniere()?->version);

        config(['kintai.maj.url' => 'http://miroir.example.test/releases.json']);
        $this->assertNull((new SourceReleases)->urlApi());
    }

    public function test_sans_depot_ni_url_rien_n_est_appele(): void
    {
        config(['kintai.maj.depot' => '', 'kintai.maj.url' => '']);
        Http::fake();

        $this->assertNull((new SourceReleases)->derniere());
        Http::assertNothingSent();
    }

    public function test_un_depot_mal_forme_est_refuse(): void
    {
        config(['kintai.maj.depot' => '../../evil?x=']);

        $this->assertNull((new SourceReleases)->urlApi());
    }
}
