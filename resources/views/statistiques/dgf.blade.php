@extends('layouts.dashboard', ['active' => 'dgf-statistiques'])

@section('title', 'Statistiques DGF '.$annee)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/statistiques.css') }}">
@endpush

@use('App\Support\TableauDeBord')
@php
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $federations = $stats['federations']->filter(fn ($l) => $l['reamenage']);
@endphp

@section('content')
    <x-page-heading title="Statistiques DGF" eyebrow="Exercice {{ $annee }}"
        :description="$vue === 'circuit'
            ? 'Exercice '.$annee.' : délai d’examen des justifications, renvois pour correction et dossiers en attente.'
            : 'Exécution des programmes réaménagés : justifications transmises, examinées et validées, montants prévus et justifiés.'" />
    @include('statistiques._filtres', ['route' => route('dgf.statistiques'), 'export' => route('dgf.statistiques.export')])
    @if ($evolution)
        @include('evolution.carte', ['evolution' => $evolution, 'titre' => 'Évolution de la '.($federationsListe[$filtres['federation']] ?? 'fédération'), 'sousTitre' => 'Dernières campagnes'])
    @endif

    @if ($stats['hors_delai'])
        <p class="stats-alerte"><x-ui-icon name="clock" /> {{ $stats['hors_delai'] }} justification{{ $stats['hors_delai'] > 1 ? 's ont été transmises' : ' a été transmise' }} après le délai de dépôt (réouverture de la DSHN).</p>
    @endif

    @if ($vue === 'graphiques')
    @include('tableau-de-bord._kpis', ['kpis' => $stats['kpis']])

    <div class="dash-grid">
        <section class="dash-card span-7" aria-labelledby="sPrevu">
            <div class="dash-card-header"><h2 id="sPrevu">Prévu et justifié validé, par fédération</h2><small>Programmes réaménagés {{ $annee }}</small></div>
            <div class="dash-card-body">
                @include('tableau-de-bord._graphique-multi', ['id' => 'g_prevu', 'labels' => $federations->map(fn ($l) => \App\Support\Statistiques::nomCourt($l['federation']->federation_name))->values()->all(),
                    'series' => [
                        ['label' => 'Prévu', 'valeurs' => $federations->pluck('montant_prevu')->values()->all(), 'couleur' => '#c9dccf'],
                        ['label' => 'Justifié validé', 'valeurs' => $federations->pluck('montant_valide')->values()->all(), 'couleur' => '#007a3d'],
                    ], 'monnaie' => true, 'hauteur' => 280])
            </div>
        </section>
        <section class="dash-card span-5" aria-labelledby="sStatuts">
            <div class="dash-card-header"><h2 id="sStatuts">Justifications par état</h2><small>Exercice {{ $annee }}</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_statuts', 'type' => 'doughnut', 'd' => $stats['statuts'], 'serie' => 'Justifications', 'hauteur' => 280, 'couleurs' => ['#d4a900', '#007a3d', '#c8191c', '#88968f']])</div>
        </section>

        <section class="dash-card span-7" aria-labelledby="sMois">
            <div class="dash-card-header"><h2 id="sMois">Validations par mois</h2><small>Date de validation par la DGF</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_mois', 'type' => 'bar', 'd' => $stats['mois'], 'serie' => 'Activités validées', 'hauteur' => 250])</div>
        </section>
        <section class="dash-card span-5" aria-labelledby="sAxes">
            <div class="dash-card-header"><h2 id="sAxes">Montant validé par axe</h2><small>Politique nationale des sports</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_axes', 'type' => 'bar', 'd' => $stats['axes'], 'serie' => 'Montant validé', 'monnaie' => true, 'hauteur' => 250, 'couleurs' => ['#007a3d', '#d4a900', '#c8191c', '#1d5aa6']])</div>
        </section>

        <section class="dash-card span-7" aria-labelledby="sTableau">
            <div class="dash-card-header"><h2 id="sTableau">Exécution par fédération</h2><a href="{{ route('dgf.federations.index', ['annee' => $annee]) }}">Fédérations et programmes</a></div>
            <div class="dash-card-body">
                @if ($federations->isEmpty())
                    <div class="dash-empty"><i class="bi bi-journal-text" aria-hidden="true"></i>Aucun programme réaménagé validé pour {{ $annee }}.</div>
                @else
                    <div class="table-responsive">
                        <table class="market-table stats-table" data-no-cartes data-pagination="10">
                            <thead><tr><th scope="col">Fédération</th><th scope="col" class="is-amount">Prévu</th><th scope="col" class="is-amount">Validé</th><th scope="col">Exécution</th></tr></thead>
                            <tbody>
                                @foreach ($federations->sortByDesc(fn ($l) => $l['montant_prevu'] > 0 ? $l['montant_valide'] / $l['montant_prevu'] : 0) as $l)
                                    @php $taux = $l['montant_prevu'] > 0 ? round($l['montant_valide'] / $l['montant_prevu'] * 100) : 0; @endphp
                                    <tr data-href="{{ route('dgf.federations.show', [$l['federation'], 'annee' => $annee]) }}">
                                        <td><a href="{{ route('dgf.federations.show', [$l['federation'], 'annee' => $annee]) }}" class="table-link">{{ $l['federation']->federation_name }}</a><small class="stats-sous">{{ $l['validees'] }} / {{ $l['activites'] }} activités validées</small></td>
                                        <td class="is-amount">{{ $fcfa($l['montant_prevu']) }}</td>
                                        <td class="is-amount">{{ $fcfa($l['montant_valide']) }}</td>
                                        <td class="stats-progression"><span>{{ $taux }} %</span><span class="stats-barre" role="img" aria-label="{{ $taux }} % exécuté"><span style="width: {{ min(100, $taux) }}%"></span></span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
        <section class="dash-card span-5" aria-labelledby="sDernieres">
            <div class="dash-card-header"><h2 id="sDernieres">Dernières justifications transmises</h2><a href="{{ route('dgf.activities.index') }}">File d’examen</a></div>
            <div class="dash-card-body">
                @if ($stats['dernieres']->isEmpty())
                    <div class="dash-empty"><i class="bi bi-inbox" aria-hidden="true"></i>Aucune justification transmise.</div>
                @else
                    <ul class="dash-list">
                        @foreach ($stats['dernieres'] as $a)
                            <li>
                                <span class="dash-initials" aria-hidden="true">{{ TableauDeBord::initiales($a->user->federation_name ?? '?') }}</span>
                                <span class="dash-list-main"><a href="{{ route('dgf.activities.show', $a) }}">{{ $a->designation }}</a><small>{{ $a->user->federation_name }} · transmise le {{ $a->submitted_at->format('d/m/Y') }}</small></span>
                                <x-status-badge :status="$a->status" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
    </div>
    @elseif ($vue === 'tableaux')
        @include('statistiques._tableaux')
    @elseif ($vue === 'circuit')
        @include('statistiques._circuit', ['circuit' => $stats['circuit'], 'seulementDgf' => true])
    @else
        @include('statistiques._ensemble', ['kpis' => $stats['kpis'], 'lienTableaux' => route('dgf.statistiques').'?'.http_build_query(array_filter(['annee' => $annee, 'federation' => $filtres['federation'] ?? null, 'categorie' => $filtres['categorie'] ?? null, 'vue' => 'tableaux']))])
    @endif
    @include('tableau-de-bord._scripts')
@endsection

@push('scripts')
    @include('statistiques._lignes-cliquables')
@endpush
