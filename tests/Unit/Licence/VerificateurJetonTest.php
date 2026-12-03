<?php

declare(strict_types=1);

namespace Tests\Unit\Licence;

use App\Licence\VerificateurJeton;
use Tests\Concerns\SigneLicences;
use Tests\TestCase;

final class VerificateurJetonTest extends TestCase
{
    use SigneLicences;

    private function verificateur(string $instance = 'inst-1', string $emetteur = 'https://licences.test'): VerificateurJeton
    {
        return new VerificateurJeton($this->clePubliqueLicence(), 'kintai', $emetteur, $instance);
    }

    public function test_un_jeton_valide_donne_ses_revendications(): void
    {
        $resultat = $this->verificateur()->verifier($this->jetonLicence('inst-1'));

        $this->assertSame('ok', $resultat['raison']);
        $this->assertSame('pro', $resultat['claims']['plan_tier'] ?? null);
    }

    public function test_jeton_vide_ou_mal_forme(): void
    {
        $this->assertSame('absent', $this->verificateur()->verifier('  ')['raison']);
        $this->assertSame('invalide', $this->verificateur()->verifier('abc.def')['raison']);
        $this->assertSame('invalide', $this->verificateur()->verifier('a.b.c')['raison']);
    }

    public function test_signature_d_une_autre_cle_refusee(): void
    {
        $this->assertSame('invalide', $this->verificateur()->verifier($this->jetonLicence('inst-1', autreCle: true))['raison']);
    }

    public function test_charge_alteree_refusee(): void
    {
        [$entete, , $signature] = explode('.', $this->jetonLicence('inst-1'));
        $faux = rtrim(strtr(base64_encode((string) json_encode(['product' => 'kintai', 'exp' => time() + 99999, 'instance_id' => 'inst-1'])), '+/', '-_'), '=');

        $this->assertSame('invalide', $this->verificateur()->verifier($entete.'.'.$faux.'.'.$signature)['raison']);
    }

    public function test_algorithme_none_ou_hs256_refuse(): void
    {
        $this->assertSame('invalide', $this->verificateur()->verifier($this->jetonLicence('inst-1', alg: 'none'))['raison']);
        $this->assertSame('invalide', $this->verificateur()->verifier($this->jetonLicence('inst-1', alg: 'HS256'))['raison']);
    }

    public function test_jeton_expire_avec_marge_d_horloge(): void
    {
        // Expiré depuis une minute : toléré (marge de 5 minutes) ; expiré depuis une heure : refusé.
        $this->assertSame('ok', $this->verificateur()->verifier($this->jetonLicence('inst-1', ['exp' => time() - 60]))['raison']);
        $this->assertSame('expire', $this->verificateur()->verifier($this->jetonLicence('inst-1', ['exp' => time() - 3600]))['raison']);
    }

    public function test_exp_invalide_ou_emission_dans_le_futur_refuse(): void
    {
        $this->assertSame('invalide', $this->verificateur()->verifier($this->jetonLicence('inst-1', ['exp' => 'bientôt']))['raison']);
        $this->assertSame('invalide', $this->verificateur()->verifier($this->jetonLicence('inst-1', ['iat' => time() + 3600]))['raison']);
    }

    public function test_produit_emetteur_et_instance_doivent_correspondre(): void
    {
        $this->assertSame('invalide', $this->verificateur()->verifier($this->jetonLicence('inst-1', ['product' => 'autre']))['raison']);
        $this->assertSame('invalide', $this->verificateur(emetteur: 'https://pirate.test')->verifier($this->jetonLicence('inst-1'))['raison']);
        $this->assertSame('invalide', $this->verificateur()->verifier($this->jetonLicence('inst-2'))['raison']);
        // Émetteur non réglé : non contrôlé.
        $this->assertSame('ok', $this->verificateur(emetteur: '')->verifier($this->jetonLicence('inst-1', ['iss' => 'ailleurs']))['raison']);
    }

    public function test_sans_cle_publique_rien_n_est_accorde(): void
    {
        $verificateur = new VerificateurJeton('', 'kintai', '', 'inst-1');

        $this->assertSame('invalide', $verificateur->verifier($this->jetonLicence('inst-1'))['raison']);
    }
}
