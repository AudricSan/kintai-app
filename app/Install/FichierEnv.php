<?php

declare(strict_types=1);

namespace App\Install;

use InvalidArgumentException;

/**
 * Écriture d'un fichier `.env` à partir d'un modèle (`.env.example`). Chaque valeur est validée puis écrite entre
 * guillemets si nécessaire : un mot de passe de base contenant `"`, `\`, `$`, `#` ou un espace ne peut ni casser la
 * ligne ni en injecter une autre ; un saut de ligne ou un octet nul est refusé (c'est une tentative d'injection,
 * pas un mot de passe).
 */
final class FichierEnv
{
    /**
     * Valeur prête à être écrite après `CLE=` (relue à l'identique par vlucas/phpdotenv).
     *
     * @throws InvalidArgumentException
     */
    public static function valeur(string $valeur): string
    {
        if (preg_match('/[\r\n\0]/', $valeur) === 1) {
            throw new InvalidArgumentException('Caractère interdit dans une valeur de configuration.');
        }

        if ($valeur === '') {
            return '';
        }

        if (preg_match('#^[A-Za-z0-9_./:@+=-]+$#', $valeur) === 1) {
            return $valeur;
        }

        return '"'.strtr($valeur, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']).'"';
    }

    /**
     * Applique les valeurs au modèle : une ligne `CLE=...` (ou `# CLE=...` en commentaire) est remplacée à sa place,
     * une clé absente est ajoutée à la fin. Les autres lignes ne changent pas.
     *
     * @param  array<string, string>  $valeurs
     *
     * @throws InvalidArgumentException
     */
    public static function appliquer(string $modele, array $valeurs): string
    {
        $lignes = preg_split('/\r\n|\n|\r/', $modele) ?: [];
        $restantes = $valeurs;

        foreach ($valeurs as $cle => $valeur) {
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $cle) !== 1) {
                throw new InvalidArgumentException("Nom de variable invalide : {$cle}");
            }

            // Valide tout de suite : rien n'est écrit si une valeur est refusée.
            self::valeur($valeur);
        }

        foreach ($lignes as $i => $ligne) {
            foreach ($restantes as $cle => $valeur) {
                if (preg_match('/^\s*#?\s*'.preg_quote($cle, '/').'=/', $ligne) === 1) {
                    $lignes[$i] = $cle.'='.self::valeur($valeur);
                    unset($restantes[$cle]);

                    break;
                }
            }
        }

        // Pas de ligne vide terminale en double.
        while ($lignes !== [] && end($lignes) === '') {
            array_pop($lignes);
        }

        if ($restantes !== []) {
            $lignes[] = '';

            foreach ($restantes as $cle => $valeur) {
                $lignes[] = $cle.'='.self::valeur($valeur);
            }
        }

        return implode("\n", $lignes)."\n";
    }
}
