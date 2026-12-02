<div>
    <h1>{{ __('backups.title') }}</h1>
    <p>{{ __('backups.intro', ['nombre' => $conserver]) }}</p>

    @if ($message !== '')
        <p role="{{ $erreur ? 'alert' : 'status' }}">{{ $message }}</p>
    @endif

    <div class="toolbar">
        <button class="button" type="button" wire:click="sauvegarder" wire:loading.attr="disabled">{{ __('backups.create_button') }}</button>
    </div>

    <section aria-labelledby="sauvegardes-liste">
        <h2 id="sauvegardes-liste">{{ __('backups.list_title') }}</h2>

        @if ($archives === [])
            <p>{{ __('backups.empty') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('backups.file') }}</th>
                        <th scope="col">{{ __('backups.date') }}</th>
                        <th scope="col">{{ __('backups.size') }}</th>
                        <th scope="col">{{ __('ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($archives as $archive)
                        <tr wire:key="archive-{{ $archive['nom'] }}">
                            <td>{{ $archive['nom'] }}</td>
                            <td>{{ \Illuminate\Support\Carbon::createFromTimestamp($archive['date'])->isoFormat('LLL') }}</td>
                            <td>{{ number_format($archive['taille'] / 1048576, 2) }} {{ __('backups.megabytes') }}</td>
                            <td>
                                <a href="{{ route('admin.backups.download', ['nom' => $archive['nom']]) }}">{{ __('backups.download') }}</a>
                                <button class="button" type="button" wire:click="supprimer('{{ $archive['nom'] }}')" wire:confirm="{{ __('backups.confirm_delete') }}">{{ __('ui.delete') }}</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section aria-labelledby="sauvegardes-aide">
        <h2 id="sauvegardes-aide">{{ __('backups.help_title') }}</h2>
        <p>{{ __('backups.schedule_help') }}</p>
        <p>{{ $cron ? __('backups.cron_enabled') : __('backups.cron_disabled') }}</p>
        <p>{{ __('backups.restore_help') }}</p>
    </section>
</div>
