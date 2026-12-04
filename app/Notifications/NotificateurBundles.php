<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Kintai\Contract\Notifications\Notificateur as NotificateurContrat;
use LogicException;
use Throwable;

/**
 * Façade du contrat (révision 4) : notifier des utilisateurs précis depuis un bundle. Garde de tenant : hors organisation
 * rien ne part, les destinataires sont lus dans la base de l'organisation courante, et seul un type déclaré par un bundle
 * actif est accepté. L'envoi lui-même est celui du noyau ({@see Notificateur} : préférences, canaux, compte actif).
 */
final class NotificateurBundles implements NotificateurContrat
{
    public function __construct(
        private readonly Notificateur $notificateur,
        private readonly TypesNotification $types,
    ) {}

    public function envoyer(array $destinataires, string $type, string $titre, array $params, string $chemin): int
    {
        if (tenant() === null) {
            throw new LogicException('Notification de bundle impossible hors organisation.');
        }

        if (! isset($this->types->declares()[$type])) {
            throw new InvalidArgumentException("Type de notification inconnu ou bundle inactif : {$type}");
        }

        // URL relative de l'application uniquement : jamais d'URL absolue ni « //hote » (l'e-mail la préfixe par notre domaine).
        if (! str_starts_with($chemin, '/') || str_starts_with($chemin, '//') || preg_match('/[\s\\\\]/', $chemin) === 1) {
            throw new InvalidArgumentException('Chemin de notification invalide : une URL relative commençant par « / » est attendue.');
        }

        $envoyes = 0;

        foreach (User::query()->actifs()->whereIn('id', array_values(array_unique(array_map('intval', $destinataires))))->get() as $utilisateur) {
            try {
                $this->notificateur->envoyer($utilisateur, $type, $titre, $params, $chemin);
                $envoyes++;
            } catch (Throwable $e) {
                Log::warning("Notification {$type} non envoyée à l'utilisateur {$utilisateur->id} : {$e->getMessage()}");
            }
        }

        return $envoyes;
    }
}
