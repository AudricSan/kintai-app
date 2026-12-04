<div>
    <h1>{{ __('shifts.title') }}</h1>

    @if ($store !== null)
        <x-planning.onglets actif="liste" :magasin="$store->id" :date="$debut?->format('Y-m-d')" />
    @endif

    <div class="toolbar">
        <div class="field">
            <label for="magasin">{{ __('shifts.store') }}</label>
            <select id="magasin" wire:model.live="magasin">
                @foreach ($magasins as $option)
                    <option value="{{ $option->id }}" @selected($store?->id === $option->id)>{{ $option->nom }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label for="semaine">{{ __('shifts.week_of') }}</label>
            <input id="semaine" type="date" wire:model.live="semaine">
        </div>

        <div class="field">
            <label for="employe">{{ __('shifts.employee') }}</label>
            <select id="employe" wire:model.live="employe">
                <option value="">{{ __('shifts.all_employees') }}</option>
                @foreach ($employes as $option)
                    <option value="{{ $option->id }}">{{ $option->nom }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label for="type">{{ __('shifts.type') }}</label>
            <select id="type" wire:model.live="type">
                <option value="">{{ __('planning.all_types') }}</option>
                @foreach ($types as $option)
                    <option value="{{ $option->id }}">{{ $option->nom }}</option>
                @endforeach
            </select>
        </div>

        @if ($peutCreer)
            <a class="button" href="{{ route('shifts.create') }}">{{ __('shifts.create_button') }}</a>
        @endif

        @if ($peutImporter)
            <a class="button" href="{{ route('shifts.import.form') }}">{{ __('shifts_import.link') }}</a>
        @endif
    </div>

    @if ($store === null)
        <p>{{ __('shifts.no_store') }}</p>
    @else
        <p>{{ $debut?->format('Y-m-d') }} – {{ $fin?->format('Y-m-d') }}</p>

        @if ($shifts->isEmpty())
            <p>{{ __('shifts.empty') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('shifts.date') }}</th>
                        <th scope="col">{{ __('shifts.employee') }}</th>
                        <th scope="col">{{ __('shifts.hours') }}</th>
                        <th scope="col">{{ __('shifts.duration') }}</th>
                        <th scope="col">{{ __('shifts.type') }}</th>
                        @if ($couts !== null)
                            <th scope="col">{{ __('shifts.cost') }}</th>
                        @endif
                        <th scope="col">{{ __('ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($shifts as $shift)
                        <tr wire:key="shift-{{ $shift->id }}">
                            <td>{{ $shift->date_locale }}</td>
                            <td>{{ $shift->employe?->nom }}</td>
                            <td>{{ $shift->debutLocal()->format('H:i') }} – {{ $shift->finLocal()->format('H:i') }}</td>
                            <td>{{ intdiv($shift->duree_minutes, 60) }}h{{ str_pad((string) ($shift->duree_minutes % 60), 2, '0', STR_PAD_LEFT) }}</td>
                            <td>
                                @if ($shift->type)
                                    <span class="color-chip" data-couleur="{{ $shift->type->couleur }}" aria-hidden="true"></span> {{ $shift->type->nom }}
                                @endif
                            </td>
                            @if ($couts !== null)
                                <td>{{ ($couts['couts'][$shift->id] ?? null) === null ? __('shifts.cost_unknown') : $couts['service']->formater($couts['couts'][$shift->id], $store->devise) }}@if ($shift->taux_ajuste !== null || $shift->minutes_ajustees !== null) <small>({{ __('shifts.adjusted') }})</small>@endif</td>
                            @endif
                            <td>
                                @if ($peutModifier)
                                    <a href="{{ route('shifts.edit', $shift) }}">{{ __('ui.edit') }}</a>
                                @endif
                                @if ($peutSupprimer)
                                    <button class="button" type="button" wire:click="supprimer({{ $shift->id }})" wire:confirm="{{ __('shifts.confirm_delete') }}">{{ __('ui.delete') }}</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($couts !== null)
                <h2>{{ __('shifts.cost_totals') }}</h2>
                <table class="table">
                    <tbody>
                        @foreach ($shifts->groupBy('user_id') as $userId => $groupe)
                            <tr>
                                <th scope="row">{{ $groupe->first()->employe?->nom }}</th>
                                <td>{{ $couts['service']->formater($couts['par_employe'][$userId] ?? 0, $store->devise) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <th scope="row">{{ __('shifts.cost_week_total', ['magasin' => $store->nom]) }}</th>
                            <td>{{ $couts['service']->formater($couts['total'], $store->devise) }}</td>
                        </tr>
                    </tbody>
                </table>
                @if ($couts['sans_taux'] > 0)
                    <p>{{ __('shifts.cost_missing_rate', ['nombre' => $couts['sans_taux']]) }}</p>
                @endif
            @endif
        @endif
    @endif
</div>
