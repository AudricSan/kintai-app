@props(['actif', 'magasin' => null, 'date' => null])

@php($parametres = array_filter(['magasin' => $magasin, 'date' => $date], fn ($valeur) => $valeur !== null && $valeur !== ''))

{{-- Les vues du planning : grille interactive, calendrier mensuel, liste. --}}
<nav class="onglets" aria-label="{{ __('planning.tabs_label') }}">
    <a href="{{ route('planning.index', $parametres) }}" @if ($actif === 'grille') aria-current="page" @endif>{{ __('planning.tab_grid') }}</a>
    <a href="{{ route('planning.month', $parametres) }}" @if ($actif === 'mois') aria-current="page" @endif>{{ __('planning.view_month') }}</a>
    <a href="{{ route('shifts.index') }}" @if ($actif === 'liste') aria-current="page" @endif>{{ __('planning.view_list') }}</a>
</nav>
