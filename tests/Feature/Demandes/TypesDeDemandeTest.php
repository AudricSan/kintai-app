<?php

declare(strict_types=1);

namespace Tests\Feature\Demandes;

use App\Demandes\TypesDeDemande;
use App\Models\Organization;
use App\Plugins\BundleActivator;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ChargeBundleDemandes;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Les types de demande n'existent que sur les organisations où le bundle est actif ; une déclaration invalide désactive le bundle. */
final class TypesDeDemandeTest extends TenancyTestCase
{
    use ChargeBundleDemandes;
    use ChargeBundles;

    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
    }

    public function test_le_type_n_existe_que_la_ou_le_bundle_est_actif(): void
    {
        $this->assertSame(Etat::Charge, $this->chargerBundleDemandes()->etat);
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'demande-test');

        $this->alpha->run(function (): void {
            $this->assertSame(['demande-test.conge'], array_keys($this->app->make(TypesDeDemande::class)->actifs()));
            $this->assertNotNull($this->app->make(TypesDeDemande::class)->trouver('demande-test.conge'));
        });
        $this->beta->run(function (): void {
            $this->assertSame([], $this->app->make(TypesDeDemande::class)->actifs());
            $this->assertNull($this->app->make(TypesDeDemande::class)->trouver('demande-test.conge'));
        });
    }

    public function test_apres_desactivation_le_type_disparait(): void
    {
        $this->chargerBundleDemandes();
        $activateur = $this->app->make(BundleActivator::class);
        $activateur->activer($this->alpha, 'demande-test');
        $activateur->desactiver($this->alpha, 'demande-test');

        $this->alpha->run(fn () => $this->assertSame([], $this->app->make(TypesDeDemande::class)->actifs()));
    }

    /** @return array<string, array{string}> */
    public static function declarationsInvalides(): array
    {
        return [
            'type qui n\'en est pas un' => ['public function typesDeDemande(): array { return [new \\stdClass]; }'],
            'fournisseur qui n\'en est pas un' => ['public function fournisseursAbsences(): array { return [new \\stdClass]; }'],
        ];
    }

    #[DataProvider('declarationsInvalides')]
    public function test_une_declaration_invalide_met_le_bundle_en_erreur(string $corps): void
    {
        $this->autoriser('decl-invalide');
        $dossier = $this->creerBundle('decl-invalide', ['contrat_revision' => 1], corps: $corps);

        $this->assertSame(Etat::EnErreur, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
    }

    public function test_declarer_des_fournisseurs_sans_la_revision_du_contrat_est_refuse(): void
    {
        $this->autoriser('sans-revision');
        $dossier = $this->creerBundle('sans-revision', corps: 'public function fournisseursAbsences(): array { return [new class implements \\Kintai\\Contract\\Absences\\FournisseurAbsences { public function absences(array $u, string $d, string $a): array { return []; } }]; }');

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($dossier);

        $this->assertSame(Etat::EnErreur, $resultat->etat);
        $this->assertStringContainsString('contrat_revision', (string) $resultat->raison);
    }

    public function test_une_permission_inconnue_dans_un_type_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('perm-inconnue');
        $corps = <<<'PHP'
public function typesDeDemande(): array
{
    return [new class implements \Kintai\Contract\Demandes\TypeDeDemande {
        public function cle(): string { return 'x'; }
        public function libelle(): string { return 'X'; }
        public function permissionDemander(): string { return 'autre.request'; }
        public function permissionApprouver(): string { return 'shifts.update'; }
        public function champs(): array { return []; }
        public function valider(array $donnees, int $demandeurId, int $storeId, ?int $demandeId): array { return $donnees; }
        public function resume(\Kintai\Contract\Demandes\DemandeVue $demande): string { return ''; }
        public function apresChangement(\Kintai\Contract\Demandes\DemandeVue $demande, ?\Kintai\Contract\Demandes\Statut $ancien): void {}
    }];
}
PHP;
        $dossier = $this->creerBundle('perm-inconnue', ['contrat_revision' => 1], corps: $corps);

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($dossier);

        $this->assertSame(Etat::EnErreur, $resultat->etat);
        $this->assertStringContainsString('Permission inconnue', (string) $resultat->raison);
    }

    public function test_le_bundle_d_exemple_reste_charge_sans_la_revision(): void
    {
        $exemple = $this->chargerExemple();

        $this->assertSame(Etat::Charge, $exemple->etat);
        $this->assertSame(0, $exemple->manifest?->contratRevision);
    }
}
