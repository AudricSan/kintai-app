<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Plugins\BundleActivations;
use Kintai\Contract\Notifications\TypeDeNotification;

/**
 * Registre des types de notification réglables : ceux du noyau (enum {@see TypeNotification}) puis ceux des bundles
 * ACTIFS sur l'organisation courante (révision 4). Le catalogue n'est jamais figé : un bundle désactivé retire ses types.
 * Clé d'un type : sa valeur pour le noyau, `<slug>:<cle>` pour un bundle (sans point : elle sert de chemin Livewire).
 */
final class TypesNotification
{
    public function __construct(private readonly BundleActivations $activations) {}

    /** @return array<string, TypeDeNotification> types des bundles actifs, par clé globale */
    public function declares(): array
    {
        $types = [];

        foreach ($this->activations->bundlesActifs() as $bundle) {
            /** @var list<TypeDeNotification> $declares */
            $declares = $bundle->declarations['notifications'] ?? [];

            foreach ($declares as $type) {
                $types[$bundle->slug().':'.$type->cle()] = $type;
            }
        }

        return $types;
    }

    /** @return array<string, string> clé => clé de langue du libellé, noyau d'abord */
    public function libelles(): array
    {
        $libelles = [];

        foreach (TypeNotification::cases() as $type) {
            $libelles[$type->value] = 'notifications.type.'.$type->value;
        }

        foreach ($this->declares() as $cle => $type) {
            $libelles[$cle] = $type->libelle();
        }

        return $libelles;
    }

    /** Clé de langue du libellé ; une clé inconnue (bundle désactivé ou retiré depuis) donne un libellé générique lisible. */
    public function libelle(string $cle): string
    {
        return $this->libelles()[$cle] ?? 'notifications.type.inconnu';
    }
}
