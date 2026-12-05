@if (isset($erreurs[$champ]))
    <p id="onb-erreur-{{ $champ }}" role="alert">{{ __($erreurs[$champ]) }}</p>
@endif
