@extends('layouts.dashboard', ['active' => 'statistiques'])

@section('title', 'Statistiques DSHN '.$annee)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/statistiques.css') }}">
@endpush

@php
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $pct = fn ($taux) => $taux !== null ? str_replace('.', ',', $taux).' %' : '-';
    $campagne = $stats['campagne'];
    $montant = $stats['montant'];
@endphp

@section('content')
    <x-page-heading title="Statistiques DSHN" eyebrow="Campagne {{ $annee }}"
        :description="\App\Support\Statistiques::descriptionVue($vue, $annee)
            ?? 'Programmes déposés, répartition de la subvention, quitus et bilan d’exécution des fédérations (fiches de renseignement '.($annee - 1).').'" />
    @include('statistiques._filtres', ['route' => role_route('statistiques'), 'export' => role_route('statistiques.export')])
    @if ($evolution)
        @include('evolution.carte', ['evolution' => $evolution, 'titre' => 'Évolution de la '.($federationsListe[$filtres['federation']] ?? 'fédération'), 'sousTitre' => 'Dernières campagnes'])
    @endif

    @if ($vue === 'graphiques')
    @include('tableau-de-bord._kpis', ['kpis' => $stats['kpis']])

    <div class="dash-grid">
        <section class="dash-card span-5" aria-labelledby="sCategories">
            <div class="dash-card-header"><h2 id="sCategories">Fédérations par catégorie</h2><small>{{ $campagne ? 'Campagne '.$annee : 'Aucune campagne' }}</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_categories', 'type' => 'doughnut', 'd' => $stats['categories'], 'serie' => 'Fédérations', 'hauteur' => 260, 'couleurs' => $stats['categories']['couleurs']])</div>
        </section>
        <section class="dash-card span-7" aria-labelledby="sMontants">
            <div class="dash-card-header"><h2 id="sMontants">Subvention par catégorie</h2><small>Montant final, sinon arbitré ou proposé</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_montants', 'type' => 'bar', 'd' => $stats['montants_categories'], 'serie' => 'Subvention', 'monnaie' => true, 'hauteur' => 260, 'couleurs' => $stats['montants_categories']['couleurs']])</div>
        </section>

        <section class="dash-card span-7" aria-labelledby="sEvolution">
            <div class="dash-card-header"><h2 id="sEvolution">Subvention répartie par campagne</h2><small>Montants finaux</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_evolution', 'type' => 'bar', 'd' => $stats['evolution'], 'serie' => 'Subvention répartie', 'monnaie' => true, 'hauteur' => 250])</div>
        </section>
        <section class="dash-card span-5" aria-labelledby="sProgrammes">
            <div class="dash-card-header"><h2 id="sProgrammes">Programmes budgétisés {{ $annee }}</h2><a href="{{ role_route('programmes.index', ['type' => 'programme_budgetise', 'annee' => $annee, 'statut' => 'tous']) }}">Voir</a></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_programmes', 'type' => 'doughnut', 'd' => $stats['programmes'], 'serie' => 'Programmes', 'hauteur' => 250, 'couleurs' => ['#007a3d', '#d4a900', '#c8191c']])</div>
        </section>

        <section class="dash-card span-12" aria-labelledby="sClassement">
            <div class="dash-card-header"><h2 id="sClassement">Classement de la campagne {{ $annee }}</h2>@if ($campagne)<a href="{{ route('campagnes.show', $campagne) }}">Campagne</a>@endif</div>
            <div class="dash-card-body">
                @if ($stats['classement']->isEmpty())
                    <div class="dash-empty"><i class="bi bi-list-ol" aria-hidden="true"></i>Aucune fédération retenue pour {{ $annee }}.</div>
                @else
                    <div class="table-responsive">
                        <table class="market-table stats-table" data-no-cartes data-pagination="10">
                            <thead><tr><th scope="col">Fédération</th><th scope="col" class="is-amount">Score</th><th scope="col">Catégorie</th><th scope="col" class="is-amount">Subvention</th><th scope="col">Quitus</th></tr></thead>
                            <tbody>
                                @foreach ($stats['classement'] as $a)
                                    <tr>
                                        <td>{{ $a->federation->federation_name }}</td>
                                        <td class="is-amount">{{ $a->score_total !== null ? 0 + $a->score_total : '-' }}</td>
                                        <td>{{ $a->score_total > 0 && $a->categorie_ajustee !== 'NON_CLASSEE' ? $a->categorie_ajustee : '-' }}</td>
                                        <td class="is-amount">{{ $montant($a) > 0 ? $fcfa($montant($a)) : '-' }}</td>
                                        <td>@if ($a->quitus_delivered_at)<span class="status-badge status-gain">Délivré</span>@else<span class="stats-muted">-</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
        <section class="dash-card span-12" aria-labelledby="sFiches">
            <div class="dash-card-header"><h2 id="sFiches">Bilan d’exécution {{ $annee - 1 }}</h2><a href="{{ role_route('fiches.index', ['annee' => $annee - 1]) }}">Fiches</a></div>
            <div class="dash-card-body">
                @if ($stats['fiches']->isEmpty())
                    <div class="dash-empty"><i class="bi bi-clipboard-data" aria-hidden="true"></i>Aucune fiche de renseignement {{ $annee - 1 }} reçue.</div>
                @else
                    <div class="table-responsive">
                        <table class="market-table stats-table" data-no-cartes data-pagination="10">
                            <thead><tr><th scope="col">Fédération</th><th scope="col" class="is-amount">Réalisation</th><th scope="col" class="is-amount">Autofinanc.</th><th scope="col" class="is-amount">Médailles</th></tr></thead>
                            <tbody>
                                @foreach ($stats['fiches'] as $f)
                                    <tr data-href="{{ role_route('fiches.show', $f) }}">
                                        <td><a href="{{ role_route('fiches.show', $f) }}" class="table-link">{{ $f->federation->federation_name }}</a></td>
                                        <td class="is-amount">{{ $pct($f->tauxRealisation()) }}</td>
                                        <td class="is-amount">{{ $pct($f->tauxAutofinancement()) }}</td>
                                        <td class="is-amount">{{ $f->totalMedailles() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
    </div>
    @elseif ($vue === 'tableaux')
        @include('statistiques._tableaux')
    @elseif ($vue === 'budget')
        @include('statistiques._budget', ['budget' => $stats['budget'],
            'lienBilan' => \App\Support\BilanCampagne::disponible($stats['budget']['campagne']) ? route('campagnes.bilan.pdf', $stats['budget']['campagne']) : null])
    @elseif ($vue === 'activites')
        @include('statistiques._activites', ['activites' => $stats['analyse_axes']])
    @elseif ($vue === 'parite')
        @include('statistiques._parite', ['parite' => $stats['parite'], 'mouvements' => $stats['mouvements']])
    @elseif ($vue === 'circuit')
        @include('statistiques._circuit', ['circuit' => $stats['circuit']])
    @else
        @include('statistiques._ensemble', ['kpis' => $stats['kpis'], 'lienTableaux' => role_route('statistiques').'?'.http_build_query(array_filter(['annee' => $annee, 'federation' => $filtres['federation'] ?? null, 'categorie' => $filtres['categorie'] ?? null, 'vue' => 'tableaux']))])
    @endif
    @include('tableau-de-bord._scripts')
@endsection

@push('scripts')
    @include('statistiques._lignes-cliquables')
@endpush
