<?php

declare(strict_types=1);

namespace Tests\Unit\Plugins;

use Kintai\Contract\Manifest;
use Kintai\Contract\ManifestInvalide;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ManifestTest extends TestCase
{
    /** @return array<string, mixed> */
    private function valide(): array
    {
        return [
            'slug' => 'exemple', 'nom' => 'Exemple', 'version' => '1.2.3', 'noyau_min' => '0.0.1',
            'auteur' => 'Kintai', 'confiance' => 'officiel', 'classe' => 'A\\B\\Bundle',
            'autoload' => ['A\\B\\' => 'src/'], 'contrat' => 1,
        ];
    }

    public function test_un_manifeste_valide_est_lu(): void
    {
        $manifest = Manifest::fromArray($this->valide());

        $this->assertSame('exemple', $manifest->slug);
        $this->assertSame(['A\\B\\' => 'src'], $manifest->autoload);
        $this->assertNull($manifest->compatibleAvec('0.0.1'));
        $this->assertNull($manifest->compatibleAvec('1.0.0'));
        $this->assertNotNull($manifest->compatibleAvec('0.0.0'));
    }

    public function test_la_revision_du_contrat_est_facultative(): void
    {
        $this->assertSame(0, Manifest::fromArray($this->valide())->contratRevision);
        $this->assertSame(1, Manifest::fromArray($this->valide() + ['contrat_revision' => 1])->contratRevision);
    }

    public function test_une_revision_future_ou_mal_formee_est_refusee(): void
    {
        foreach ([5, -1, '1', 1.5] as $revision) {
            try {
                Manifest::fromArray($this->valide() + ['contrat_revision' => $revision]);
                $this->fail('Révision acceptée à tort : '.var_export($revision, true));
            } catch (ManifestInvalide) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @return array<string, array{string, mixed}> */
    public static function champsInvalides(): array
    {
        return [
            'slug absent' => ['slug', null],
            'slug majuscules' => ['slug', 'Exemple'],
            'slug avec point' => ['slug', 'a.b'],
            'version non semver' => ['version', '1.2'],
            'noyau_min non semver' => ['noyau_min', 'latest'],
            'confiance inconnue' => ['confiance', 'super'],
            'classe invalide' => ['classe', 'A B'],
            'contrat différent' => ['contrat', 2],
            'contrat en texte' => ['contrat', '1'],
            'autoload vide' => ['autoload', []],
            'autoload qui remonte' => ['autoload', ['A\\' => '../hors']],
            'autoload absolu' => ['autoload', ['A\\' => '/etc']],
            'autoload lecteur' => ['autoload', ['A\\' => 'C:\\x']],
            'autoload sans antislash final' => ['autoload', ['A' => 'src/']],
        ];
    }

    #[DataProvider('champsInvalides')]
    public function test_un_champ_invalide_est_refuse(string $champ, mixed $valeur): void
    {
        $donnees = $this->valide();

        if ($valeur === null) {
            unset($donnees[$champ]);
        } else {
            $donnees[$champ] = $valeur;
        }

        $this->expectException(ManifestInvalide::class);
        Manifest::fromArray($donnees);
    }

    public function test_un_fichier_absent_ou_non_json_est_refuse(): void
    {
        $this->expectException(ManifestInvalide::class);
        Manifest::fromFile(__DIR__.'/introuvable.json');
    }

    public function test_les_chemins_sur(): void
    {
        $this->assertTrue(Manifest::cheminRelatifSur('src/Vues'));
        $this->assertTrue(Manifest::cheminRelatifSur('routes.php'));
        $this->assertFalse(Manifest::cheminRelatifSur('../x'));
        $this->assertFalse(Manifest::cheminRelatifSur('a/../../x'));
        $this->assertFalse(Manifest::cheminRelatifSur('a\\..\\x'));
        $this->assertFalse(Manifest::cheminRelatifSur('/abs'));
        $this->assertFalse(Manifest::cheminRelatifSur(''));
    }
}
