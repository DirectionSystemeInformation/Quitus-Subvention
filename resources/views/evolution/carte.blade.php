{{-- Carte « Évolution de la fédération » (fiche fédération, statistiques). Variables : $evolution ; $titre, $sousTitre (facultatifs). --}}
<section class="card evolution-carte" aria-labelledby="evolutionTitre">
    <div class="card-header">
        <h2 class="card-title" id="evolutionTitre">{{ $titre ?? 'Évolution sur les dernières campagnes' }}</h2>
        @if (! empty($sousTitre))<span class="evolution-sous-titre">{{ $sousTitre }}</span>@endif
    </div>
    @include('evolution.bloc', ['evolution' => $evolution])
</section>
