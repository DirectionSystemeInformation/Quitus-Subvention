@extends('layouts.dashboard', ['active' => 'statistiques'])

@section('title', 'Mes statistiques '.$annee)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/statistiques.css') }}">
@endpush

@php
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $etats = ['brouillon' => ['Brouillon', 'status-muted'], 'soumis' => ['En contrôle DGF', 'status-neutral'], 'valide' => ['Validée', 'status-gain'], 'rejete' => ['À corriger', 'status-loss']];
@endphp

{{-- Statistiques de la fédération connectée : uniquement ses propres données. --}}
@section('content')
    <x-page-heading title="Mes statistiques" eyebrow="{{ auth()->user()->federation_name }}"
        description="Vos activités justifiées, les montants validés par la DGF et les subventions reçues, campagne après campagne.">
    </x-page-heading>
    @include('statistiques._filtres', ['route' => route('statistiques.federation'), 'export' => route('statistiques.federation.export')])
    @include('evolution.carte', ['evolution' => $evolution, 'titre' => 'Mes dernières campagnes', 'sousTitre' => 'Subvention, réalisation et exécution'])

    @if ($vue === 'graphiques')
    @include('tableau-de-bord._kpis', ['kpis' => $stats['kpis']])

    <div class="dash-grid">
        <section class="dash-card span-5" aria-labelledby="fStatuts">
            <div class="dash-card-header"><h2 id="fStatuts">Mes activités par état</h2><small>Exercice {{ $annee }}</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_statuts', 'type' => 'doughnut', 'd' => $stats['statuts'], 'serie' => 'Activités', 'hauteur' => 260, 'couleurs' => ['#007a3d', '#1d5aa6', '#88968f', '#c8191c']])</div>
        </section>
        <section class="dash-card span-7" aria-labelledby="fAxes">
            <div class="dash-card-header"><h2 id="fAxes">Montant validé par axe</h2><small>Politique nationale des sports</small></div>
            <div class="dash-card-body">
                @if ($stats['axes']['valeurs'])
                    @include('tableau-de-bord._graphique', ['id' => 'g_axes', 'type' => 'bar', 'd' => $stats['axes'], 'serie' => 'Montant validé', 'monnaie' => true, 'hauteur' => 260, 'couleurs' => ['#007a3d', '#d4a900', '#c8191c', '#1d5aa6']])
                @else
                    <div class="dash-empty"><i class="bi bi-bar-chart" aria-hidden="true"></i>Aucune activité validée pour {{ $annee }}.</div>
                @endif
            </div>
        </section>

        <section class="dash-card span-7" aria-labelledby="fSubventions">
            <div class="dash-card-header"><h2 id="fSubventions">Subventions reçues par campagne</h2><small>Montants finaux</small></div>
            <div class="dash-card-body">
                @if ($stats['subventions']['valeurs'])
                    @include('tableau-de-bord._graphique', ['id' => 'g_subventions', 'type' => 'bar', 'd' => $stats['subventions'], 'serie' => 'Subvention', 'monnaie' => true, 'hauteur' => 250])
                @else
                    <div class="dash-empty"><i class="bi bi-bank" aria-hidden="true"></i>Aucune subvention attribuée pour le moment.</div>
                @endif
            </div>
        </section>
        <section class="dash-card span-5" aria-labelledby="fMois">
            <div class="dash-card-header"><h2 id="fMois">Validations par mois</h2><small>Date de validation par la DGF</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_mois', 'type' => 'bar', 'd' => $stats['mois'], 'serie' => 'Activités validées', 'hauteur' => 250])</div>
        </section>

        <section class="dash-card span-12" aria-labelledby="fActivites">
            <div class="dash-card-header"><h2 id="fActivites">Mes activités {{ $annee }}</h2><a href="{{ route('activities.index', ['annee' => $annee]) }}">Activités réalisées</a></div>
            <div class="dash-card-body">
                @if ($stats['activites']->isEmpty())
                    <div class="dash-empty"><i class="bi bi-list-check" aria-hidden="true"></i>Aucune activité déclarée pour {{ $annee }}.</div>
                @else
                    <div class="table-responsive">
                        <table class="market-table stats-table" data-no-cartes data-pagination="10">
                            <thead><tr><th scope="col">Activité</th><th scope="col">État</th><th scope="col" class="is-amount">Montant</th><th scope="col" class="is-amount">Pièces</th><th scope="col">Validée le</th></tr></thead>
                            <tbody>
                                @foreach ($stats['activites'] as $a)
                                    <tr data-href="{{ route('activities.show', $a) }}">
                                        <td><a href="{{ route('activities.show', $a) }}" class="table-link">{{ $a->designation }}</a>@if ($a->axe)<span class="stats-sous">Axe {{ $a->axe }}</span>@endif</td>
                                        <td><span class="status-badge {{ $etats[$a->status][1] ?? 'status-muted' }}">{{ $etats[$a->status][0] ?? $a->status }}</span></td>
                                        <td class="is-amount">{{ $a->montant !== null ? $fcfa($a->montant) : '-' }}</td>
                                        <td class="is-amount">{{ $a->documents_count }}</td>
                                        <td>{{ $a->validated_at?->format('d/m/Y') ?? '-' }}</td>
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
    @else
        @include('statistiques._ensemble', ['kpis' => $stats['kpis'], 'lienTableaux' => route('statistiques.federation').'?'.http_build_query(array_filter(['annee' => $annee, 'federation' => $filtres['federation'] ?? null, 'categorie' => $filtres['categorie'] ?? null, 'vue' => 'tableaux']))])
    @endif
    @include('tableau-de-bord._scripts')
@endsection

@push('scripts')
    @include('statistiques._lignes-cliquables')
@endpush
