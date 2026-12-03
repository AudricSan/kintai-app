@props(['user', 'taille' => 'sm'])
{{-- Avatar : image servie par la route tenant authentifiée, sinon initiales. Décoratif (le nom est à côté). --}}
@php($url = $user->urlAvatar($taille === 'sm'))
@if ($url !== null)
    <img class="avatar avatar--{{ $taille }}" src="{{ $url }}" alt="" width="{{ $taille === 'sm' ? 32 : 128 }}" height="{{ $taille === 'sm' ? 32 : 128 }}" loading="lazy">
@else
    <span class="avatar avatar--{{ $taille }} avatar--initiales" aria-hidden="true">{{ $user->initiales() }}</span>
@endif
