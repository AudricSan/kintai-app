<div>
    <h1>{{ __('bundles.title') }}</h1>

    @if ($message !== '')
        <p role="{{ $erreur ? 'alert' : 'status' }}">{{ $message }}</p>
    @endif

    <p>{{ __('bundles.intro') }}</p>

    @if ($actions !== [])
        <div class="toolbar">
            @foreach ($actions as $action)
                <a class="button" href="{{ $action->url }}">{{ $action->libelle }}</a>
            @endforeach
        </div>
    @endif

    @if ($bundles === [])
        <p>{{ __('bundles.none') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('bundles.name') }}</th>
                    <th scope="col">{{ __('bundles.version') }}</th>
                    <th scope="col">{{ __('bundles.trust') }}</th>
                    <th scope="col">{{ __('bundles.status') }}</th>
                    <th scope="col">{{ __('ui.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($bundles as $bundle)
                    <tr wire:key="bundle-{{ $bundle['slug'] }}">
                        <th scope="row">
                            {{ $bundle['nom'] }}
                            @if ($bundle['auteur'] !== '')<br><small>{{ $bundle['auteur'] }}</small>@endif
                            @foreach ($bundle['avertissements'] as $avertissement)
                                <p role="note">{{ $avertissement }}</p>
                            @endforeach
                        </th>
                        <td>{{ $bundle['version'] }}</td>
                        <td>{{ __('bundles.level.'.$bundle['niveau']) }}</td>
                        <td>
                            <span class="badge">{{ $bundle['actif'] ? __('bundles.active') : __('bundles.inactive') }}</span>
                        </td>
                        <td>
                            @if ($bundle['actif'])
                                <button class="button" type="button" wire:click="desactiver('{{ $bundle['slug'] }}')" wire:confirm="{{ __('bundles.confirm_deactivate', ['bundle' => $bundle['nom']]) }}">{{ __('bundles.deactivate') }}</button>
                            @elseif ($bundle['activable'])
                                <button class="button" type="button" wire:click="activer('{{ $bundle['slug'] }}')">{{ __('bundles.activate') }}</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
