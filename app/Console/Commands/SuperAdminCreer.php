<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\SuperAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Crée un super-admin de la plateforme SaaS. Le mot de passe est saisi en invite masquée (jamais en argument,
 * jamais écrit dans l'historique du shell).
 */
class SuperAdminCreer extends Command
{
    protected $signature = 'kintai:super-admin:creer {email : adresse e-mail de connexion} {--nom= : nom affiché}';

    protected $description = 'Crée un super-administrateur de la plateforme SaaS';

    public function handle(): int
    {
        if (config('kintai.mode') !== 'saas') {
            $this->error('Le super-admin n\'existe qu\'en mode SaaS (KINTAI_MODE=saas).');

            return self::FAILURE;
        }

        $email = mb_strtolower(trim((string) $this->argument('email')));
        $nom = trim((string) ($this->option('nom') ?: strstr($email, '@', true)));

        $motDePasse = (string) $this->secret('Mot de passe');

        if ($motDePasse !== (string) $this->secret('Confirmer le mot de passe')) {
            $this->error('Les deux mots de passe ne correspondent pas.');

            return self::FAILURE;
        }

        $validateur = Validator::make(
            ['email' => $email, 'nom' => $nom, 'password' => $motDePasse],
            [
                'email' => ['required', 'email', 'max:255', Rule::unique('super_admins', 'email')],
                'nom' => ['required', 'string', 'max:255'],
                'password' => ['required', Password::defaults()],
            ],
        );

        if ($validateur->fails()) {
            foreach ($validateur->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        SuperAdmin::query()->create(['nom' => $nom, 'email' => $email, 'password' => $motDePasse]);
        $this->info("Super-admin {$email} créé.");

        return self::SUCCESS;
    }
}
