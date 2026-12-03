<?php

declare(strict_types=1);

namespace Kintai\Bundles\Exemple\Http;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

/** Page du carnet de notes de l'organisation courante. */
final class ExempleController
{
    public function __construct(private readonly Factory $vues) {}

    public function __invoke(): View
    {
        $notes = DB::table('exemple_notes')->orderByDesc('id')->limit(20)->get();

        return $this->vues->first(['exemple::index'], ['notes' => $notes]);
    }
}
