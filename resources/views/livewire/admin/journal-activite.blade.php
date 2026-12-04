<div>
    <h1>{{ __('activity.title') }}</h1>
    <p>{{ __('activity.intro') }}</p>

    <div class="toolbar">
        <div class="field">
            <label for="du">{{ __('activity.from') }}</label>
            <input id="du" type="date" wire:model.live="du">
        </div>

        <div class="field">
            <label for="au">{{ __('activity.to') }}</label>
            <input id="au" type="date" wire:model.live="au">
        </div>

        <div class="field">
            <label for="utilisateur">{{ __('activity.user') }}</label>
            <select id="utilisateur" wire:model.live="utilisateur">
                <option value="">{{ __('activity.all_users') }}</option>
                @foreach ($utilisateurs as $u)
                    <option value="{{ $u->id }}">{{ $u->nom }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label for="action">{{ __('activity.action') }}</label>
            <select id="action" wire:model.live="action">
                <option value="">{{ __('activity.all_actions') }}</option>
                @foreach ($actions as $nom)
                    <option value="{{ $nom }}">{{ __('activity.action.'.$nom) }}</option>
                @endforeach
            </select>
        </div>

        <div class="field">
            <label for="magasin">{{ __('activity.store') }}</label>
            <select id="magasin" wire:model.live="magasin">
                <option value="">{{ __('activity.all_stores') }}</option>
                @foreach ($magasins as $m)
                    <option value="{{ $m->id }}">{{ $m->nom }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if ($lignes->isEmpty())
        <p>{{ __('activity.empty') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('activity.col_date') }}</th>
                    <th scope="col">{{ __('activity.col_user') }}</th>
                    <th scope="col">{{ __('activity.col_action') }}</th>
                    <th scope="col">{{ __('activity.col_subject') }}</th>
                    <th scope="col">{{ __('activity.col_store') }}</th>
                    <th scope="col">{{ __('activity.col_details') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lignes as $ligne)
                    <tr wire:key="activite-{{ $ligne->id }}">
                        <td>{{ $ligne->created_at?->format('Y-m-d H:i:s') }}</td>
                        <td>{{ $ligne->acteur?->nom ?? ($ligne->user_id !== null ? '#'.$ligne->user_id : __('activity.system')) }}</td>
                        <td>{{ \Illuminate\Support\Facades\Lang::has('activity.action.'.$ligne->action) ? __('activity.action.'.$ligne->action) : $ligne->action }}</td>
                        <td>
                            @if ($ligne->sujet_type !== null)
                                {{ \Illuminate\Support\Facades\Lang::has('activity.subject.'.$ligne->sujet_type) ? __('activity.subject.'.$ligne->sujet_type) : $ligne->sujet_type }} #{{ $ligne->sujet_id }}
                            @endif
                        </td>
                        <td>{{ $ligne->store_id === null ? '' : ($nomsMagasins[$ligne->store_id] ?? '#'.$ligne->store_id) }}</td>
                        <td>
                            @foreach ($ligne->meta ?? [] as $cle => $valeur)
                                <span class="badge">{{ $cle }} : {{ is_array($valeur) ? implode(', ', $valeur) : $valeur }}</span>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <nav aria-label="{{ __('activity.pagination') }}" class="toolbar">
            <button class="button" type="button" wire:click="precedente" @disabled($pageCourante <= 1)>{{ __('activity.previous') }}</button>
            <span>{{ __('activity.page_of', ['page' => $pageCourante, 'pages' => $pages, 'total' => $total]) }}</span>
            <button class="button" type="button" wire:click="suivante" @disabled($pageCourante >= $pages)>{{ __('activity.next') }}</button>
        </nav>
    @endif
</div>
