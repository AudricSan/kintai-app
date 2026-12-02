<div>
    <h1>{{ __('notifications.title') }}</h1>

    <p class="actions">
        <button class="button button--ghost" type="button" wire:click="toutMarquerLu">{{ __('notifications.mark_all_read') }}</button>
        <a href="{{ route('notifications.preferences') }}">{{ __('notifications.preferences_title') }}</a>
    </p>

    @if ($notifications->isEmpty())
        <p>{{ __('notifications.empty') }}</p>
    @else
        <ul class="notifications">
            @foreach ($notifications as $notification)
                <li wire:key="notification-{{ $notification->id }}" class="notification{{ $notification->read_at === null ? ' notification--unread' : '' }}">
                    <span class="notification__texte">{{ \App\Notifications\Rendu::texte((string) ($notification->data['titre'] ?? ''), (array) ($notification->data['params'] ?? [])) }}</span>
                    <time class="notification__date" datetime="{{ $notification->created_at?->toIso8601String() }}">{{ $notification->created_at?->format('Y-m-d H:i') }}</time>
                    @php($chemin = (string) ($notification->data['chemin'] ?? ''))
                    @if (str_starts_with($chemin, '/') && ! str_starts_with($chemin, '//'))
                        <a href="{{ $chemin }}">{{ __('notifications.open') }}</a>
                    @endif
                    @if ($notification->read_at === null)
                        <button class="button button--ghost" type="button" wire:click="marquerLue('{{ $notification->id }}')">{{ __('notifications.mark_read') }}</button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
