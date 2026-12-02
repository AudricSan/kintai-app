@component('layouts.app', ['titre' => __('planning.title'), 'large' => true])
    @php($libelleMois = $premier->locale(app()->getLocale())->translatedFormat('F Y'))
    @php($requete = ['magasin' => $store->id, 'employe' => $employe ?: null, 'type' => $type ?: null])

    <h1>{{ __('planning.title') }}</h1>

    <x-planning.onglets actif="mois" :magasin="$store->id" :date="$premier->format('Y-m-d')" />

    {{-- Filtres instantanés : le formulaire se soumet à chaque changement (app.js, data-auto-submit), sans bouton. --}}
    <form class="toolbar" method="get" action="{{ route('planning.month') }}" data-auto-submit>
        <input type="hidden" name="date" value="{{ $premier->format('Y-m-d') }}">

        <div class="field">
            <label for="mois-magasin">{{ __('planning.store') }}</label>
            <select id="mois-magasin" name="magasin">
                @foreach ($magasins as $option)
                    <option value="{{ $option->id }}" @selected($option->id === $store->id)>{{ $option->nom }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label for="mois-employe">{{ __('planning.employee_filter') }}</label>
            <select id="mois-employe" name="employe">
                <option value="">{{ __('planning.all_employees') }}</option>
                @foreach ($employes as $option)
                    <option value="{{ $option->id }}" @selected($option->id === $employe)>{{ $option->nom }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label for="mois-type">{{ __('planning.type_filter') }}</label>
            <select id="mois-type" name="type">
                <option value="">{{ __('planning.all_types') }}</option>
                @foreach ($types as $option)
                    <option value="{{ $option->id }}" @selected($option->id === $type)>{{ $option->nom }}</option>
                @endforeach
            </select>
        </div>

        <div class="planning__groupe">
            <a class="button button--ghost" href="{{ route('planning.month', $requete + ['date' => $precedent]) }}">{{ __('planning.prev') }}</a>
            <a class="button button--ghost" href="{{ route('planning.month', $requete + ['date' => $aujourdhui]) }}">{{ __('planning.today') }}</a>
            <a class="button button--ghost" href="{{ route('planning.month', $requete + ['date' => $suivant]) }}">{{ __('planning.next') }}</a>
        </div>
    </form>

    <h2 class="planning__periode">{{ $libelleMois }}</h2>

    <table class="mois">
        <caption class="sr-only">{{ __('planning.month_caption', ['mois' => $libelleMois, 'magasin' => $store->nom]) }}</caption>
        <thead>
            <tr>
                @foreach ($jours as $numero)
                    <th scope="col">{{ __('ui.weekday_'.$numero) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($semaines as $semaine)
                <tr>
                    @foreach ($semaine as $jour)
                        @php($cle = $jour->format('Y-m-d'))
                        @php($duJour = $shifts->get($cle, collect()))
                        @php($urlJour = route('planning.index', ['magasin' => $store->id, 'date' => $cle, 'vue' => 'jour']))
                        <td class="{{ $jour->month !== $premier->month ? 'mois__jour--hors' : '' }} {{ $cle === $aujourdhui ? 'mois__jour--aujourdhui' : '' }}">
                            <a class="mois__numero" href="{{ $urlJour }}" aria-label="{{ __('planning.day_open', ['jour' => $jour->locale(app()->getLocale())->translatedFormat('l j F')]) }}">{{ $jour->day }}</a>
                            @foreach ($absences[$cle] ?? [] as $absence)
                                <span class="mois__absence">{{ $absence }}</span>
                            @endforeach
                            @foreach ($duJour->take(3) as $shift)
                                <span class="mois__shift" @if ($shift->type) data-couleur="{{ $shift->type->couleur }}" @endif>{{ $shift->debutLocal()->format('H:i') }} {{ $shift->employe?->nom }}</span>
                            @endforeach
                            @if ($duJour->count() > 3)
                                <a class="mois__plus" href="{{ $urlJour }}">{{ __('planning.more', ['n' => $duJour->count() - 3]) }}</a>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endcomponent
