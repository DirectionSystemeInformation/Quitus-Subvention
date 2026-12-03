{{-- Fédérations à suivre (tableau de bord DSHN) : $aSuivre = FederationsASuivre::liste().
     Sans JavaScript, toutes les lignes s'affichent ; avec, filtres par priorité et six lignes avant « Afficher les autres ». --}}
@php
    $elevees = $aSuivre->where('priorite', 'elevee')->count();
    $surveiller = $aSuivre->count() - $elevees;
@endphp
<section @class(['suivi-carte', 'is-vide' => $aSuivre->isEmpty()]) aria-labelledby="suiviTitre" data-suivi>
    <header class="suivi-tete">
        <h2 id="suiviTitre">Fédérations à suivre</h2>
        <div class="suivi-tete-actions">
            <span>Calculé à l’ouverture · {{ $aSuivre->count() }} {{ $aSuivre->count() > 1 ? 'fédérations' : 'fédération' }}</span>
            @if ($aSuivre->isNotEmpty())
                <a class="btn btn-sm" href="{{ role_route('federations-a-suivre.export', ['format' => 'xlsx']) }}"><x-ui-icon name="download" /> Excel</a>
                <a class="btn btn-sm" href="{{ role_route('federations-a-suivre.export', ['format' => 'pdf']) }}"><x-ui-icon name="file" /> PDF</a>
            @endif
        </div>
    </header>
    @if ($aSuivre->isEmpty())
        <p class="suivi-intro">Aucune fédération à suivre avec les seuils actuels : pas de justification en retard, de renvoi répété ni d’échéance proche.</p>
    @else
        <p class="suivi-intro">Justifications en retard, documents renvoyés plusieurs fois, subvention peu justifiée, score en baisse ou échéance proche : chaque alerte donne sa raison.</p>
        <div class="suivi-filtres" role="group" aria-label="Filtrer par priorité" data-suivi-filtres hidden>
            <button type="button" class="suivi-filtre" aria-pressed="true" data-filtre="toutes">Toutes ({{ $aSuivre->count() }})</button>
            <button type="button" class="suivi-filtre" aria-pressed="false" data-filtre="elevee" @disabled(! $elevees)>Priorité élevée ({{ $elevees }})</button>
            <button type="button" class="suivi-filtre" aria-pressed="false" data-filtre="surveiller" @disabled(! $surveiller)>À surveiller ({{ $surveiller }})</button>
        </div>
        <ul class="suivi-liste">
            @foreach ($aSuivre as $ligne)
                <li class="suivi-ligne" data-priorite="{{ $ligne['priorite'] }}">
                    <span class="suivi-point is-{{ $ligne['priorite'] }}" aria-hidden="true"></span>
                    <div class="suivi-nom">
                        <strong>{{ $ligne['federation']->federation_name }}</strong>
                        <small>@if ($ligne['categorie'])Catégorie {{ $ligne['categorie'] }} · @endif{{ $ligne['priorite'] === 'elevee' ? 'priorité élevée' : 'à surveiller' }}</small>
                    </div>
                    <ul class="suivi-signaux" aria-label="Raisons">
                        @foreach ($ligne['signaux'] as $signal)<li @class(['suivi-signal', 'is-fort' => $signal['fort']])>{{ $signal['texte'] }}</li>@endforeach
                    </ul>
                    <a class="btn btn-sm" href="{{ role_route('federations.show', $ligne['federation']) }}">Voir la fédération<span class="sr-only"> {{ $ligne['federation']->federation_name }}</span></a>
                </li>
            @endforeach
        </ul>
        <button type="button" class="btn btn-sm suivi-plus" data-suivi-plus hidden></button>
    @endif
    <p class="suivi-pied">Priorité élevée : retard ou manquement constaté. À surveiller : tendance ou échéance proche. <a href="{{ role_route('delais.index') }}#suiviSeuilsTitre">Régler les seuils</a></p>
</section>
@push('scripts')<script src="{{ asset_versionne('js/federations-a-suivre.js') }}"></script>@endpush
