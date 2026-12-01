{{-- Cloche de l'en-tête : derniers avis de l'utilisateur (voir AppServiceProvider, avis.js). --}}
@php
    $avisNonLus ??= 0;
    $avisRecents ??= collect();
@endphp
<div class="platform-avis" data-avis>
    <button type="button" class="platform-avis-toggle" aria-expanded="false" aria-controls="avisPanneau"
        aria-label="Avis{{ $avisNonLus ? ' : '.$avisNonLus.' non lu'.($avisNonLus > 1 ? 's' : '') : '' }}">
        <x-ui-icon name="bell" />
        @if ($avisNonLus)<span class="platform-avis-count" aria-hidden="true">{{ $avisNonLus > 99 ? '99+' : $avisNonLus }}</span>@endif
    </button>
    <div class="platform-avis-panel" id="avisPanneau" hidden>
        <div class="platform-avis-head">
            <strong>Avis</strong>
            @if ($avisNonLus)
                <form method="POST" action="{{ route('avis.tout-lire') }}">@csrf<button type="submit">Tout marquer comme lu</button></form>
            @endif
        </div>
        @forelse ($avisRecents as $avis)
            @include('avis._ligne', ['avis' => $avis, 'compact' => true])
        @empty
            <p class="platform-avis-vide">Aucun avis pour le moment.</p>
        @endforelse
        <a class="platform-avis-all" href="{{ route('avis.index') }}">Voir tous les avis</a>
    </div>
</div>
