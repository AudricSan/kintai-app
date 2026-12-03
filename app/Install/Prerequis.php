<?php

declare(strict_types=1);

namespace App\Install;

/**
 * Prérequis du serveur : version de PHP, extensions, droits d'écriture. Chaque contrôle porte une clé de traduction
 * (`install.req_*`) ; un contrôle « critique » en échec bloque l'installation, les autres avertissent seulement.
 */
final class Prerequis
{
    private const PHP_MINIMUM = '8.3.0';

    /** @var list<string> */
    private const EXTENSIONS_REQUISES = ['mbstring', 'openssl', 'pdo', 'ctype', 'json', 'tokenizer', 'xml', 'fileinfo', 'dom'];

    public function __construct(private readonly string $base) {}

    /**
     * @return list<array{cle: string, ok: bool, critique: bool, detail: string}>
     */
    public function verifier(): array
    {
        $resultats = [];

        $resultats[] = $this->ligne('php', version_compare(PHP_VERSION, self::PHP_MINIMUM, '>='), true, PHP_VERSION.' (>= '.self::PHP_MINIMUM.')');

        foreach (self::EXTENSIONS_REQUISES as $extension) {
            $resultats[] = $this->ligne('ext_'.$extension, extension_loaded($extension), true, $extension);
        }

        $pilotes = array_values(array_filter(['pdo_sqlite', 'pdo_mysql'], extension_loaded(...)));
        $resultats[] = $this->ligne('database_driver', $pilotes !== [], true, $pilotes === [] ? 'pdo_sqlite, pdo_mysql' : implode(', ', $pilotes));

        // Recommandées : sans elles l'installation marche, une fonction en pâtit.
        $resultats[] = $this->ligne('ext_zip', extension_loaded('zip'), false, 'zip (sauvegardes)');
        $resultats[] = $this->ligne('ext_curl', extension_loaded('curl'), false, 'curl');

        $resultats[] = $this->ligne('vendor', is_file($this->base.'/vendor/autoload.php'), true, 'vendor/');
        $resultats[] = $this->ligne('assets', is_file($this->base.'/public/build/manifest.json'), true, 'public/build/');

        foreach (['storage', 'storage/framework', 'storage/logs', 'bootstrap/cache', 'database'] as $dossier) {
            $resultats[] = $this->ligne('writable', $this->inscriptible($this->base.'/'.$dossier), true, $dossier.'/');
        }

        // Le `.env` : existant et inscriptible, ou créable à la racine.
        $env = $this->base.'/.env';
        $envOk = is_file($env) ? is_writable($env) : is_writable($this->base);
        $resultats[] = $this->ligne('writable', $envOk, true, '.env');

        return $resultats;
    }

    /** Aucun contrôle critique en échec. */
    public function bloquant(): bool
    {
        foreach ($this->verifier() as $ligne) {
            if ($ligne['critique'] && ! $ligne['ok']) {
                return true;
            }
        }

        return false;
    }

    private function inscriptible(string $dossier): bool
    {
        return is_dir($dossier) && is_writable($dossier);
    }

    /** @return array{cle: string, ok: bool, critique: bool, detail: string} */
    private function ligne(string $cle, bool $ok, bool $critique, string $detail): array
    {
        return ['cle' => $cle, 'ok' => $ok, 'critique' => $critique, 'detail' => $detail];
    }
}
