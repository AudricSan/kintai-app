<?php

declare(strict_types=1);

if (! function_exists('csp_nonce')) {
    /** Nonce CSP de la requête courante (vide hors requête web : aucun script inline autorisé). */
    function csp_nonce(): string
    {
        return app()->bound('csp.nonce') ? (string) app('csp.nonce') : '';
    }
}
