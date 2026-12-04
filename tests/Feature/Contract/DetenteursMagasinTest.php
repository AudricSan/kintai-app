<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Auth\DetenteursMagasinNoyau;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use Kintai\Contract\ContractVersion;
use Kintai\Contract\Droits\DetenteursMagasin;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\DonneRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Révision 7 : service DetenteursMagasin (recherche inverse « qui détient cette clé sur ce magasin »). */
final class DetenteursMagasinTest extends TenancyTestCase
{
    use DonneRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        $this->a = Store::factory()->create();
        $this->b = Store::factory()->create();
    }

    private function service(): DetenteursMagasin
    {
        return $this->app->make(DetenteursMagasin::class);
    }

    /**
     * Les identifiants renvoyés qui appartiennent à ces utilisateurs, dans l'ordre reçu ; vérifie aussi tri et absence de doublon
     * sur la liste complète (la base de test peut contenir d'autres comptes, par exemple le propriétaire de l'organisation).
     *
     * @param  list<int>  $ids
     * @param  list<User>  $utilisateurs
     * @return list<int>
     */
    private function parmi(array $ids, array $utilisateurs): array
    {
        $trie = array_values(array_unique($ids));
        sort($trie);
        $this->assertSame($trie, $ids);

        return array_values(array_intersect($ids, array_map(fn (User $u): int => $u->id, $utilisateurs)));
    }

    public function test_la_revision_courante_est_au_moins_la_7_et_le_service_est_lie(): void
    {
        $this->assertGreaterThanOrEqual(7, ContractVersion::REVISION);
        $this->assertInstanceOf(DetenteursMagasinNoyau::class, $this->service());
    }

    public function test_role_de_magasin_et_role_global_sont_listes_sans_doublon_et_tries(): void
    {
        $surA = $this->avecDroits(User::factory()->create(), ['shifts.view'], $this->a);
        $surB = $this->avecDroits(User::factory()->create(), ['shifts.view'], $this->b);
        $global = $this->avecDroits(User::factory()->create(), ['shifts.view'], null);
        // Même utilisateur par deux rôles : un seul identifiant.
        $this->avecDroits($global, ['shifts.view'], $this->a);

        $this->assertSame([$surA->id, $global->id], $this->parmi($this->service()->detenteurs('shifts.view', $this->a->id), [$surA, $surB, $global]));
        $this->assertSame([$surB->id, $global->id], $this->parmi($this->service()->detenteurs('shifts.view', $this->b->id), [$surA, $surB, $global]));
    }

    public function test_une_autre_cle_n_est_pas_renvoyee(): void
    {
        $this->avecDroits(User::factory()->create(), ['shifts.view'], $this->a);

        $this->assertSame([], $this->service()->detenteurs('shifts.update', $this->a->id));
    }

    public function test_un_compte_inactif_est_ecarte(): void
    {
        $this->avecDroits(User::factory()->create(['actif' => false]), ['shifts.view'], null);
        $actif = $this->avecDroits(User::factory()->create(), ['shifts.view'], $this->a);

        $ids = $this->service()->detenteurs('shifts.view', $this->a->id);
        $this->assertContains($actif->id, $ids);
        $this->assertSame([], array_values(array_diff($ids, User::query()->actifs()->pluck('id')->all())));
    }

    public function test_une_cle_de_bundle_inactif_ne_donne_aucun_detenteur(): void
    {
        $this->avecDroits(User::factory()->create(), ['bundle-absent.gerer'], null);

        $this->assertSame([], $this->service()->detenteurs('bundle-absent.gerer', $this->a->id));
    }

    public function test_hors_organisation_personne(): void
    {
        $this->avecDroits(User::factory()->create(), ['shifts.view'], null);
        $service = $this->service();
        tenancy()->end();

        $this->assertSame([], $service->detenteurs('shifts.view', $this->a->id));
    }

    public function test_isolation_entre_organisations(): void
    {
        $this->avecDroits(User::factory()->create(), ['shifts.view'], null);

        tenancy()->initialize($this->organisation('beta', 'beta.example.test'));
        $this->assertSame([], $this->service()->detenteurs('shifts.view', $this->a->id));
    }

    public function test_le_contrat_ne_reference_jamais_de_classe_de_l_application(): void
    {
        foreach (Finder::create()->files()->name('DetenteursMagasin.php')->in(base_path('src/Contract')) as $fichier) {
            $this->assertDoesNotMatchRegularExpression('/(?<![A-Za-z0-9_])(App|Illuminate)\\\\/', $fichier->getContents(), $fichier->getPathname());
        }
    }
}
