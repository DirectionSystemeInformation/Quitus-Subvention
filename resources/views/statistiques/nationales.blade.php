@extends('layouts.dashboard', ['active' => 'statistiques'])

@section('title', 'Statistiques nationales '.$annee)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/statistiques.css') }}">
@endpush

@php
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $campagne = $stats['campagne'];
    $montant = $stats['montant'];
@endphp

{{-- Synthèse nationale en lecture seule : DG, comité d'arbitrage, cabinet du ministre. --}}
@section('content')
    <x-page-heading title="Statistiques nationales" eyebrow="Campagne {{ $annee }}"
        :description="\App\Support\Statistiques::descriptionVue($vue, $annee)
            ?? 'Répartition de la subvention entre les fédérations, quitus délivrés et exécution financière des programmes.'" />
    @include('statistiques._filtres', ['route' => route('statistiques.nationales'), 'export' => route('statistiques.nationales.export')])
    @if ($evolution)
        @include('evolution.carte', ['evolution' => $evolution, 'titre' => 'Évolution de la '.($federationsListe[$filtres['federation']] ?? 'fédération'), 'sousTitre' => 'Dernières campagnes'])
    @endif

    @if ($vue === 'graphiques')
    @include('tableau-de-bord._kpis', ['kpis' => $stats['kpis']])

    <div class="dash-grid">
        <section class="dash-card span-5" aria-labelledby="nCategories">
            <div class="dash-card-header"><h2 id="nCategories">Fédérations par catégorie</h2><small>{{ $campagne ? 'Campagne '.$annee : 'Aucune campagne' }}</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_categories', 'type' => 'doughnut', 'd' => $stats['categories'], 'serie' => 'Fédérations', 'hauteur' => 260, 'couleurs' => $stats['categories']['couleurs']])</div>
        </section>
        <section class="dash-card span-7" aria-labelledby="nMontants">
            <div class="dash-card-header"><h2 id="nMontants">Subvention par catégorie</h2><small>Montant final, sinon arbitré ou proposé</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_montants', 'type' => 'bar', 'd' => $stats['montants_categories'], 'serie' => 'Subvention', 'monnaie' => true, 'hauteur' => 260, 'couleurs' => $stats['montants_categories']['couleurs']])</div>
        </section>

        <section class="dash-card span-7" aria-labelledby="nEvolution">
            <div class="dash-card-header"><h2 id="nEvolution">Subvention répartie par campagne</h2><small>Montants finaux</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_evolution', 'type' => 'bar', 'd' => $stats['evolution'], 'serie' => 'Subvention répartie', 'monnaie' => true, 'hauteur' => 250])</div>
        </section>
        <section class="dash-card span-5" aria-labelledby="nStatuts">
            <div class="dash-card-header"><h2 id="nStatuts">Justifications par état</h2><small>Exercice {{ $annee }}</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_statuts', 'type' => 'doughnut', 'd' => $stats['statuts'], 'serie' => 'Justifications', 'hauteur' => 250, 'couleurs' => ['#d4a900', '#007a3d', '#c8191c', '#88968f']])</div>
        </section>

        <section class="dash-card span-12" aria-labelledby="nClassement">
            <div class="dash-card-header"><h2 id="nClassement">Classement de la campagne {{ $annee }}</h2>@if ($campagne)<a href="{{ route('campagnes.show', $campagne) }}">Campagne</a>@endif</div>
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

        <section class="dash-card span-12" aria-labelledby="nExecution">
            <div class="dash-card-header"><h2 id="nExecution">Exécution financière par fédération</h2><small>Programmes réaménagés {{ $annee }}</small></div>
            <div class="dash-card-body">
                @if ($stats['execution']->isEmpty())
                    <div class="dash-empty"><i class="bi bi-journal-text" aria-hidden="true"></i>Aucun programme réaménagé validé pour {{ $annee }}.</div>
                @else
                    <div class="table-responsive">
                        <table class="market-table stats-table" data-no-cartes data-pagination="10">
                            <thead><tr><th scope="col">Fédération</th><th scope="col" class="is-amount">Prévu</th><th scope="col" class="is-amount">Justifié validé</th><th scope="col">Exécution</th></tr></thead>
                            <tbody>
                                @foreach ($stats['execution'] as $l)
                                    @php $taux = $l['montant_prevu'] > 0 ? min(100, $l['montant_valide'] / $l['montant_prevu'] * 100) : 0; @endphp
                                    <tr>
                                        <td>{{ $l['federation']->federation_name }}</td>
                                        <td class="is-amount">{{ $fcfa($l['montant_prevu']) }}</td>
                                        <td class="is-amount">{{ $fcfa($l['montant_valide']) }}</td>
                                        <td class="stats-progression"><span>{{ \App\Support\Statistiques::decimal($taux) }} % · {{ $l['validees'] }}/{{ $l['activites'] }} activités</span><span class="stats-barre" role="img" aria-label="{{ \App\Support\Statistiques::decimal($taux) }} % exécuté"><span style="width: {{ $taux }}%"></span></span></td>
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
    @else
        @include('statistiques._ensemble', ['kpis' => $stats['kpis'], 'lienTableaux' => route('statistiques.nationales').'?'.http_build_query(array_filter(['annee' => $annee, 'federation' => $filtres['federation'] ?? null, 'categorie' => $filtres['categorie'] ?? null, 'vue' => 'tableaux']))])
    @endif
    @include('tableau-de-bord._scripts')
@endsection
