<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\File;

/**
 * Racine d'application factice, jetable, pour les tests de l'installateur : on n'écrit jamais dans le vrai `.env`.
 * Elle reçoit juste ce que l'installateur lit (modèle .env.example, langues, gabarit, manifeste Vite).
 */
trait CreeBaseInstallation
{
    protected string $baseInstallation;

    protected function creerBaseInstallation(bool $avecEnvExemple = true): string
    {
        $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kintai-install-'.uniqid('', true);

        foreach (['storage/framework', 'storage/logs', 'bootstrap/cache', 'database', 'vendor', 'public/build', 'resources/install', 'lang'] as $dossier) {
            File::makeDirectory($base.'/'.$dossier, 0777, true);
        }

        File::put($base.'/vendor/autoload.php', '<?php');
        File::copy(base_path('public/build/manifest.json'), $base.'/public/build/manifest.json');
        File::copy(base_path('resources/install/page.php'), $base.'/resources/install/page.php');

        foreach (['fr', 'en', 'ja'] as $code) {
            File::copy(base_path("lang/{$code}.json"), $base."/lang/{$code}.json");
        }

        if ($avecEnvExemple) {
            File::copy(base_path('.env.example'), $base.'/.env.example');
        }

        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($base));

        return $this->baseInstallation = $base;
    }

    /** @return array<string, string> saisie valide pour une installation SQLite */
    protected function saisieValide(): array
    {
        return [
            'langue' => 'fr',
            'base' => 'sqlite',
            'db_hote' => '', 'db_port' => '', 'db_nom' => '', 'db_utilisateur' => '', 'db_mot_de_passe' => '',
            'app_url' => 'https://kintai.example.test',
            'organisation_nom' => 'Café du Port',
            'proprietaire_nom' => 'Alice Martin',
            'proprietaire_email' => 'Alice@Example.test',
            'mot_de_passe' => 'Motdepasse-Solide1',
            'mot_de_passe_confirmation' => 'Motdepasse-Solide1',
            'licence_cle' => '',
        ];
    }
}
