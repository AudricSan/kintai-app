{{ $texte }}
@if ($commentaire !== '')

{{ __('notifications.comment', ['commentaire' => $commentaire]) }}
@endif

{{ __('notifications.open') }} : {{ $url }}
