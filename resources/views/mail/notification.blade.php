<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <title>{{ $sujet }}</title>
    </head>
    {{-- Courriel sans ressource distante ni style : lisible partout, rendu dans la langue du destinataire. --}}
    <body>
        <p>{{ $texte }}</p>
        @if ($commentaire !== '')
            <p>{{ __('notifications.comment', ['commentaire' => $commentaire]) }}</p>
        @endif
        <p><a href="{{ $url }}">{{ __('notifications.open') }}</a></p>
    </body>
</html>
