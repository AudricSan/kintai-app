<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light dark">
        <title>{{ __('planning.print_title', ['magasin' => $store->nom, 'debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d')]) }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    {{-- Page autonome (pas de menu) : A4 paysage, 7 jours sur une page, sans colonne de noms. --}}
    <body @if ($autoprint) data-autoprint @endif>
        <main class="impression">
            <header class="impression__entete">
                <h1 class="impression__titre">{{ __('planning.print_title', ['magasin' => $store->nom, 'debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d')]) }}</h1>
                <div class="no-print">
                    <button class="button" type="button" data-print>{{ __('planning.print') }}</button>
                    <a class="button button--ghost" href="{{ $retour }}">{{ __('planning.print_back') }}</a>
                </div>
            </header>

            <div class="impression__jours">
                @foreach ($jours as $cle => $entrees)
                    <section class="impression__jour" aria-labelledby="jour-{{ $cle }}">
                        <h2 class="impression__jour-titre" id="jour-{{ $cle }}">{{ \Carbon\CarbonImmutable::parse($cle)->locale(app()->getLocale())->translatedFormat('l j M') }}</h2>
                        <ul class="impression__liste">
                            @forelse ($entrees as $entree)
                                <li class="impression__entree" @if ($entree['couleur']) data-couleur="{{ $entree['couleur'] }}" @endif>
                                    <span class="impression__heures">{{ $entree['heures'] }}</span>
                                    {{ $entree['nom'] }}@if ($entree['type']) <small>({{ $entree['type'] }})</small>@endif
                                    @if ($entree['suite']) <small>{{ __('planning.print_continued') }}</small>@endif
                                </li>
                            @empty
                                <li class="impression__entree">{{ __('planning.print_empty') }}</li>
                            @endforelse
                        </ul>
                    </section>
                @endforeach
            </div>
        </main>
    </body>
</html>
