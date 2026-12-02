<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Licence\ActionsLicence;
use App\Licence\Licence;
use App\Licence\ReponseLicence;
use Illuminate\Console\Command;

/** Revalide la licence auprès du serveur (tâche planifiée quotidienne). Sans effet en SaaS ou sans clé. */
class LicenceVerifier extends Command
{
    protected $signature = 'kintai:licence:verifier';

    protected $description = 'Revalide la licence auprès du serveur de licences';

    public function handle(Licence $licence, ActionsLicence $actions): int
    {
        if (! $licence->active()) {
            $this->line('Licence sans objet (SaaS ou serveur de licences non configuré).');

            return self::SUCCESS;
        }

        $reponse = $actions->verifier();

        if ($reponse === null) {
            $this->line('Aucune clé de licence : palier gratuit.');

            return self::SUCCESS;
        }

        $etat = $licence->etat()->etat;

        // Une panne n'est pas un échec de la commande : le mode dégradé garde les droits.
        $this->line(match ($reponse->resultat) {
            ReponseLicence::VALIDE => "Licence valide ({$etat}).",
            ReponseLicence::REFUSEE => "Licence refusée par le serveur : {$reponse->erreur} ({$etat}).",
            default => "Serveur de licences non joint : mode dégradé ({$etat}).",
        });

        return self::SUCCESS;
    }
}
