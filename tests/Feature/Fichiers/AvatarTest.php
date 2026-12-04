<?php

declare(strict_types=1);

namespace Tests\Feature\Fichiers;

use App\Fichiers\Avatars;
use App\Fichiers\ImageAvatar;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Profil\Edit as ProfilEdit;
use App\Livewire\Users\Form as UsersForm;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class AvatarTest extends TenancyTestCase
{
    use GereRoles;

    private const MARQUEUR = 'SECRET-GPS-MARKER';

    private Organization $alpha;

    private Organization $beta;

    private Store $a;

    private Store $b;

    private User $manager;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        tenancy()->initialize($this->alpha);
        // Organisation initialisée par le test (comme les autres tests d'écrans) ; l'isolation des routes est couverte par RouteGuardTest.
        $this->withoutMiddleware(ResolveOrganization::class);

        $this->a = Store::factory()->create();
        $this->b = Store::factory()->create();
        $this->manager = $this->donnerRole(User::factory()->create(['nom' => 'Manager A']), 'manager', $this->a);
        $this->ana = User::factory()->create(['nom' => 'Ana Martin']);
        $this->ana->stores()->attach($this->a->id);
    }

    /** Image PNG ou JPEG valide, en octets. */
    private function image(string $format = 'png', int $largeur = 300, int $hauteur = 200): string
    {
        $im = imagecreatetruecolor($largeur, $hauteur);
        imagefilledrectangle($im, 0, 0, $largeur, $hauteur, (int) imagecolorallocate($im, 200, 30, 30));
        ob_start();
        $format === 'jpeg' ? imagejpeg($im) : imagepng($im);

        return (string) ob_get_clean();
    }

    /** JPEG portant un segment EXIF (ImageDescription = marqueur). */
    private function jpegAvecExif(): string
    {
        $jpeg = $this->image('jpeg');
        $texte = self::MARQUEUR."\0";
        $tiff = 'II'."\x2A\x00".pack('V', 8).pack('v', 1).pack('vvVV', 0x010E, 2, strlen($texte), 26).pack('V', 0).$texte;
        $app1 = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\0\0".$tiff;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    private function fichier(string $octets, string $nom = 'photo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, $octets);
    }

    private function stocke(User $user, bool $miniature = false): string
    {
        $chemin = app(Avatars::class)->cheminDe($user->refresh(), $miniature);
        $this->assertNotNull($chemin);

        return (string) Storage::disk('local')->get($chemin);
    }

    public function test_un_avatar_valide_est_redimensionne_et_stocke_sur_le_disque_prive(): void
    {
        $this->actingAs($this->ana);

        Livewire::test(ProfilEdit::class)
            ->set('avatar', $this->fichier($this->image('png', 600, 300)))
            ->call('envoyerAvatar')
            ->assertHasNoErrors();

        $grand = getimagesizefromstring($this->stocke($this->ana));
        $petit = getimagesizefromstring($this->stocke($this->ana, true));
        $this->assertSame([256, 256], [$grand[0], $grand[1]]);
        $this->assertSame([64, 64], [$petit[0], $petit[1]]);
        $this->assertSame(ImageAvatar::extensionSortie() === 'webp' ? IMAGETYPE_WEBP : IMAGETYPE_JPEG, $grand[2]);

        // Disque privé de l'organisation : rien dans le disque public.
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertNotNull($this->ana->refresh()->urlAvatar());
    }

    public function test_un_fichier_qui_n_est_pas_une_image_est_refuse(): void
    {
        $this->actingAs($this->ana);

        Livewire::test(ProfilEdit::class)
            ->set('avatar', $this->fichier('Bonjour, ceci est du texte.', 'photo.png'))
            ->call('envoyerAvatar')
            ->assertHasErrors('avatar');

        $this->assertNull($this->ana->refresh()->avatar);
    }

    public function test_svg_et_php_deguises_sont_refuses(): void
    {
        $this->actingAs($this->ana);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><script>alert(1)</script></svg>';

        Livewire::test(ProfilEdit::class)
            ->set('avatar', $this->fichier($svg, 'avatar.svg'))
            ->call('envoyerAvatar')
            ->assertHasErrors('avatar')
            ->set('avatar', $this->fichier('<?php system($_GET["c"]);', 'avatar.jpg'))
            ->call('envoyerAvatar')
            ->assertHasErrors('avatar')
            ->set('avatar', $this->fichier('GIF89a<?php system("id"); ?>', 'avatar.png'))
            ->call('envoyerAvatar')
            ->assertHasErrors('avatar');

        $this->assertNull($this->ana->refresh()->avatar);
    }

    public function test_une_image_trop_petite_ou_trop_grande_est_refusee(): void
    {
        $this->actingAs($this->ana);

        Livewire::test(ProfilEdit::class)
            ->set('avatar', $this->fichier($this->image('png', 20, 20)))
            ->call('envoyerAvatar')
            ->assertHasErrors('avatar')
            ->set('avatar', $this->fichier($this->image('png', ImageAvatar::COTE_MAX + 1, 70)))
            ->call('envoyerAvatar')
            ->assertHasErrors('avatar');
    }

    public function test_les_metadonnees_exif_et_le_contenu_ajoute_sont_supprimes(): void
    {
        $original = $this->jpegAvecExif();
        $this->assertSame(self::MARQUEUR, trim((string) (exif_read_data('data://image/jpeg;base64,'.base64_encode($original))['ImageDescription'] ?? '')), 'fixture EXIF invalide');

        $this->actingAs($this->ana);
        // Polyglotte : un vrai JPEG suivi de code PHP.
        Livewire::test(ProfilEdit::class)
            ->set('avatar', $this->fichier($original.'<?php system("id"); ?>', 'photo.jpg'))
            ->call('envoyerAvatar')
            ->assertHasNoErrors();

        foreach ([false, true] as $miniature) {
            $octets = $this->stocke($this->ana, $miniature);
            $this->assertStringNotContainsString(self::MARQUEUR, $octets);
            $this->assertStringNotContainsString('Exif', $octets);
            $this->assertStringNotContainsString('<?php', $octets);
        }
    }

    public function test_le_remplacement_supprime_l_ancien_fichier_et_retirer_supprime_tout(): void
    {
        $this->actingAs($this->ana);
        $disque = Storage::disk('local');
        $composant = Livewire::test(ProfilEdit::class)
            ->set('avatar', $this->fichier($this->image()))
            ->call('envoyerAvatar');

        $anciens = $disque->allFiles('avatars');
        $this->assertCount(2, $anciens);

        $composant->set('avatar', $this->fichier($this->image('jpeg')))->call('envoyerAvatar')->assertHasNoErrors();

        $nouveaux = $disque->allFiles('avatars');
        $this->assertCount(2, $nouveaux);
        $this->assertSame([], array_intersect($anciens, $nouveaux));

        $composant->call('retirerAvatar');
        $this->assertSame([], $disque->allFiles('avatars'));
        $this->assertNull($this->ana->refresh()->avatar);
    }

    public function test_supprimer_un_utilisateur_emporte_son_avatar(): void
    {
        app(Avatars::class)->remplacer($this->ana, $this->image());
        $this->assertCount(2, Storage::disk('local')->allFiles('avatars'));

        $this->ana->delete();

        $this->assertSame([], Storage::disk('local')->allFiles('avatars'));
    }

    public function test_le_profil_modifie_le_nom_et_la_langue(): void
    {
        $this->actingAs($this->ana);

        Livewire::test(ProfilEdit::class)
            ->set('nom', 'Ana M.')
            ->set('locale', 'ja')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->set('locale', 'xx')
            ->call('enregistrer')
            ->assertHasErrors('locale');

        $this->assertSame('Ana M.', $this->ana->refresh()->nom);
        $this->assertSame('ja', $this->ana->locale);
    }

    public function test_un_manager_modifie_l_avatar_d_un_employe_de_son_magasin(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(UsersForm::class, ['user' => $this->ana])
            ->set('avatar', $this->fichier($this->image()))
            ->call('envoyerAvatar')
            ->assertHasNoErrors();

        $this->assertNotNull($this->ana->refresh()->avatar);
    }

    public function test_sans_droit_sur_l_employe_l_avatar_est_refuse(): void
    {
        $etranger = User::factory()->create();
        $etranger->stores()->attach($this->b->id);
        $simple = $this->donnerRole(User::factory()->create(), 'employee', $this->a);
        $this->actingAs($simple);

        // L'employé n'a même pas accès à l'écran ; un identifiant forgé ne contourne rien.
        Livewire::test(UsersForm::class, ['user' => $this->ana])->assertForbidden();

        $this->actingAs($this->manager);
        // Manager du magasin A : l'employé du magasin B est hors de son périmètre.
        Livewire::test(UsersForm::class, ['user' => $etranger])->assertForbidden();
    }

    public function test_le_service_sert_l_avatar_avec_des_en_tetes_sures(): void
    {
        app(Avatars::class)->remplacer($this->ana, $this->image());
        $this->actingAs($this->ana);

        $reponse = $this->get('/utilisateurs/'.$this->ana->id.'/avatar/256');

        $reponse->assertOk();
        $reponse->assertHeader('Content-Type', ImageAvatar::typeMime(ImageAvatar::extensionSortie()));
        $reponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', (string) $reponse->headers->get('Cache-Control'));
        $this->assertNotNull($reponse->headers->get('ETag'));
        // La politique stricte du contrôleur n'est pas écrasée par celle des pages (le middleware global ne la remplace pas).
        $reponse->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertSame([256, 256], array_slice(getimagesizefromstring((string) $reponse->getContent()), 0, 2));

        $this->get('/utilisateurs/'.$this->ana->id.'/avatar/64')->assertOk();
        // Tailles hors liste : route inexistante, aucun chemin fourni par le client.
        $this->get('/utilisateurs/'.$this->ana->id.'/avatar/..%2F..%2F.env')->assertNotFound();
        $this->get('/utilisateurs/'.$this->ana->id.'/avatar/512')->assertNotFound();
    }

    public function test_l_avatar_n_est_pas_servi_aux_invites_ni_sans_droit(): void
    {
        app(Avatars::class)->remplacer($this->ana, $this->image());

        $this->get('/utilisateurs/'.$this->ana->id.'/avatar/256')->assertRedirect();

        // Employé d'un autre magasin, sans users.view : 403.
        $autre = User::factory()->create();
        $autre->stores()->attach($this->b->id);
        $this->actingAs($autre);
        $this->get('/utilisateurs/'.$this->ana->id.'/avatar/256')->assertForbidden();

        // Collègue du même magasin : autorisé.
        $collegue = User::factory()->create();
        $collegue->stores()->attach($this->a->id);
        $this->actingAs($collegue);
        $this->get('/utilisateurs/'.$this->ana->id.'/avatar/256')->assertOk();

        // Utilisateur sans avatar : 404.
        $this->get('/utilisateurs/'.$autre->id.'/avatar/256')->assertForbidden();
        $this->actingAs($this->ana);
        $this->get('/utilisateurs/'.$collegue->id.'/avatar/256')->assertNotFound();
    }

    public function test_un_avatar_d_une_organisation_n_est_pas_lisible_depuis_une_autre(): void
    {
        app(Avatars::class)->remplacer($this->ana, $this->image());
        $id = $this->ana->id;
        $chemin = app(Avatars::class)->cheminDe($this->ana->refresh(), false);

        tenancy()->initialize($this->beta);
        $this->assertFalse(Storage::disk('local')->exists((string) $chemin));
        // Même identifiant côté beta, avatar forgé vers un jeton quelconque : le fichier n'existe pas dans cette organisation.
        $intrus = User::factory()->create(['id' => $id]);
        $intrus->forceFill(['avatar' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.webp'])->save();
        $this->actingAs($intrus);
        $this->get('/utilisateurs/'.$id.'/avatar/256')->assertNotFound();
    }

    public function test_les_initiales_servent_de_repli(): void
    {
        $this->assertSame('AM', $this->ana->initiales());
        $this->assertSame('田', User::factory()->make(['nom' => '田中'])->initiales());
        $this->assertSame('?', User::factory()->make(['nom' => ' '])->initiales());
        $this->assertNull($this->ana->urlAvatar());
    }
}
