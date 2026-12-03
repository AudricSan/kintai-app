<?php

// Seules les valeurs qui diffèrent de la configuration par défaut de Livewire sont listées ici
// (le reste est fusionné depuis le paquet).
return [

    // Build d'Alpine compatible CSP : aucune évaluation dynamique (`unsafe-eval`),
    // donc les expressions des directives `wire:` doivent rester simples.
    'csp_safe' => true,

];
