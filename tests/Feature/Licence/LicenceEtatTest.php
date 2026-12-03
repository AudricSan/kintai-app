<?php

declare(strict_types=1);

namespace Tests\Feature\Licence;

use App\Licence\Licence;
use App\Licence\LicenceEtat;
use App\Licence\ReglagesCentraux;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SigneLicences;
use Tests\TestCase;

/** États de la licence déduits du jeton signé stocké : jamais d'une valeur crue sur parole. */
final class LicenceEtatTest extends TestCase
{
    use RefreshDatabase;
    use SigneLicences;

    private ReglagesCentraux $reglages;

    private Licence $licence;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'kintai.mode' => 'selfhosted',
            'kintai.licence.url' => 'https://licences.test/api/v1',
            'kintai.licence.cle_publique_b64' => base64_encode($this->clePubliqueLicence()),
            'kintai.licence.emetteur' => 'https://licences.test',
        ]);

        $this->reglages = new ReglagesCentraux;
        $this->licence = new Licence($this->reglages);
    }

    /** @param  array<string, string>  $en_plus */
    private function installer(string $cle = 'CLE-1', ?string $jeton = null, array $en_plus = []): void
    {
        $this->reglages->definirPlusieurs(array_merge([
            'licence.cle' => $cle,
            'licence.jeton' => $jeton ?? $this->jetonLicence($this->licence->instanceId()),
            'licence.valide_le' => now()->toIso8601String(),
        ], $en_plus));
    }

    public function test_sans_serveur_configure_ou_en_saas_la_licence_est_sans_objet(): void
    {
        config(['kintai.licence.url' => '']);
        $this->assertSame(LicenceEtat::INACTIVE, $this->licence->etat()->etat);
        $this->assertNull($this->licence->limite('max_stores'));
        $this->assertNull($this->licence->bundlesAccordes());

        config(['kintai.licence.url' => 'https://licences.test/api/v1', 'kintai.mode' => 'saas']);
        $this->installer();
        $this->assertSame(LicenceEtat::INACTIVE, $this->licence->etat()->etat);
        $this->assertNull($this->licence->limite('max_stores'));
    }

    public function test_une_url_sans_https_n_active_pas_la_licence(): void
    {
        config(['kintai.licence.url' => 'http://licences.test/api/v1']);

        $this->assertFalse($this->licence->active());
    }

    public function test_sans_cle_c_est_le_palier_gratuit(): void
    {
        $this->assertSame(LicenceEtat::GRATUITE, $this->licence->etat()->etat);
        $this->assertSame(1, $this->licence->limite('max_stores'));
        $this->assertSame(15, $this->licence->limite('max_employees'));
        $this->assertSame(5, $this->licence->limite('max_bundles'));
        $this->assertNull($this->licence->bundlesAccordes());
        $this->assertTrue($this->licence->accordeLeBundle('timeoff'));
    }

    public function test_une_liste_blanche_du_palier_gratuit_reste_une_restriction_facultative(): void
    {
        config(['kintai.licence.gratuit.bundles' => ['timeoff']]);

        $this->assertSame(['timeoff'], $this->licence->bundlesAccordes());
        $this->assertFalse($this->licence->accordeLeBundle('autre'));
    }

    public function test_une_licence_valide_accorde_ses_limites_et_ses_bundles(): void
    {
        $this->installer();

        $etat = $this->licence->etat();

        $this->assertSame(LicenceEtat::ACTIVE, $etat->etat);
        $this->assertSame('pro', $etat->palier());
        $this->assertSame(5, $this->licence->limite('max_stores'));
        $this->assertSame(50, $this->licence->limite('max_employees'));
        $this->assertTrue($this->licence->accordeLeBundle('timeoff'));
        $this->assertFalse($this->licence->accordeLeBundle('autre'));
    }

    public function test_limite_nulle_ou_absente_du_jeton_est_illimitee(): void
    {
        $this->installer(jeton: $this->jetonLicence($this->licence->instanceId(), ['limits' => ['max_stores' => null, 'bundles' => '*']]));

        $this->assertNull($this->licence->limite('max_stores'));
        $this->assertNull($this->licence->limite('max_employees'));
        $this->assertNull($this->licence->bundlesAccordes());
    }

    public function test_jeton_sans_revendication_bundles_accorde_tous_les_bundles(): void
    {
        $this->installer(jeton: $this->jetonLicence($this->licence->instanceId(), ['limits' => ['max_stores' => 2]]));

        $this->assertNull($this->licence->bundlesAccordes());
    }

    public function test_serveur_injoignable_avec_jeton_valide_est_le_mode_degrade(): void
    {
        $this->installer(en_plus: ['licence.derniere_erreur' => LicenceEtat::DIAGNOSTIC_INJOIGNABLE]);

        $etat = $this->licence->etat();

        $this->assertSame(LicenceEtat::DEGRADEE, $etat->etat);
        $this->assertTrue($etat->accordeLesDroits());
        $this->assertSame(5, $this->licence->limite('max_stores'));
    }

    public function test_jeton_expire_hors_ligne_retombe_sur_le_palier_gratuit(): void
    {
        $this->installer(jeton: $this->jetonLicence($this->licence->instanceId(), ['exp' => time() - 86400]));

        $this->assertSame(LicenceEtat::EXPIREE, $this->licence->etat()->etat);
        $this->assertSame(1, $this->licence->limite('max_stores'));
    }

    public function test_jeton_expire_et_serveur_injoignable(): void
    {
        $this->installer(
            jeton: $this->jetonLicence($this->licence->instanceId(), ['exp' => time() - 86400]),
            en_plus: ['licence.derniere_erreur' => LicenceEtat::DIAGNOSTIC_INJOIGNABLE],
        );

        $etat = $this->licence->etat();

        $this->assertSame(LicenceEtat::INJOIGNABLE, $etat->etat);
        $this->assertFalse($etat->accordeLesDroits());
        $this->assertTrue($etat->estProbleme());
    }

    public function test_refus_explicite_du_serveur_retire_les_droits_meme_avec_un_jeton_valide(): void
    {
        foreach (['license_suspended' => LicenceEtat::SUSPENDUE, 'license_revoked' => LicenceEtat::REVOQUEE, 'license_expired' => LicenceEtat::EXPIREE, 'not_activated' => LicenceEtat::REFUSEE] as $code => $attendu) {
            $this->installer(en_plus: ['licence.refus' => $code]);

            $this->assertSame($attendu, $this->licence->etat()->etat, $code);
            $this->assertSame(1, $this->licence->limite('max_stores'));
        }
    }

    public function test_jeton_forge_ou_d_une_autre_installation_ne_donne_aucun_droit(): void
    {
        // Signé par une autre clé.
        $this->installer(jeton: $this->jetonLicence($this->licence->instanceId(), autreCle: true));
        $this->assertSame(LicenceEtat::REFUSEE, $this->licence->etat()->etat);
        $this->assertSame(1, $this->licence->limite('max_stores'));

        // Bien signé mais lié à une autre instance.
        $this->installer(jeton: $this->jetonLicence('autre-instance'));
        $this->assertSame(LicenceEtat::REFUSEE, $this->licence->etat()->etat);
    }

    public function test_sans_cle_publique_configuree_un_jeton_n_accorde_rien(): void
    {
        config(['kintai.licence.cle_publique_b64' => '']);
        $this->installer();

        $this->assertSame(LicenceEtat::REFUSEE, $this->licence->etat()->etat);
    }

    public function test_l_instance_id_est_stable(): void
    {
        $premier = $this->licence->instanceId();

        $this->assertSame($premier, (new Licence(new ReglagesCentraux))->instanceId());
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $premier);
    }
}
