@extends('layouts.dashboard', ['active' => 'plateforme'])

@section('title', 'Statistiques de la plateforme')

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/statistiques.css') }}">
@endpush

@section('content')
    <x-page-heading title="Statistiques de la plateforme" eyebrow="Administration"
        description="Comptes, connexions et activité de la plateforme Quitus sur les 30 derniers jours et les 12 derniers mois.">
        <div class="stats-export" role="group" aria-label="Exporter ces statistiques">
            <a class="btn" href="{{ route('admin.plateforme.export', ['format' => 'xlsx']) }}"><x-ui-icon name="download" /> Excel</a>
            <a class="btn" href="{{ route('admin.plateforme.export', ['format' => 'pdf']) }}"><x-ui-icon name="file" /> PDF</a>
        </div>
    </x-page-heading>

    @include('statistiques._vues', ['base' => route('admin.plateforme'), 'requete' => []])
    @if ($vue === 'graphiques')
    @include('tableau-de-bord._kpis', ['kpis' => $stats['kpis']])

    <div class="dash-grid">
        <section class="dash-card span-7" aria-labelledby="pConnexions">
            <div class="dash-card-header"><h2 id="pConnexions">Connexions réussies par jour</h2><small>30 derniers jours</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_connexions', 'type' => 'bar', 'd' => $stats['connexions'], 'serie' => 'Connexions', 'hauteur' => 250])</div>
        </section>
        <section class="dash-card span-5" aria-labelledby="pStatuts">
            <div class="dash-card-header"><h2 id="pStatuts">Comptes fédération</h2><a href="{{ route('admin.federations.index') }}">Fédérations</a></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_statuts', 'type' => 'doughnut', 'd' => $stats['statuts'], 'serie' => 'Fédérations', 'hauteur' => 250, 'couleurs' => ['#007a3d', '#d4a900', '#c8191c']])</div>
        </section>

        <section class="dash-card span-7" aria-labelledby="pJournal">
            <div class="dash-card-header"><h2 id="pJournal">Actions enregistrées par mois</h2><a href="{{ route('admin.activity-log.index') }}">Journal d’activité</a></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_journal', 'type' => 'bar', 'd' => $stats['journal'], 'serie' => 'Actions', 'hauteur' => 250])</div>
        </section>
        <section class="dash-card span-5" aria-labelledby="pRoles">
            <div class="dash-card-header"><h2 id="pRoles">Comptes par profil</h2><a href="{{ route('admin.users.index') }}">Comptes agents</a></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_roles', 'type' => 'bar', 'd' => $stats['roles'], 'serie' => 'Comptes', 'hauteur' => 250])</div>
        </section>

        <section class="dash-card span-12" aria-labelledby="pSecurite">
            <div class="dash-card-header"><h2 id="pSecurite">Derniers événements de sécurité</h2><a href="{{ route('admin.securite.index') }}">Journal de sécurité</a></div>
            <div class="dash-card-body">
                @if ($stats['securite']->isEmpty())
                    <div class="dash-empty"><i class="bi bi-shield-check" aria-hidden="true"></i>Aucun événement enregistré.</div>
                @else
                    <ul class="dash-list">
                        @foreach ($stats['securite'] as $e)
                            <li>
                                <span class="dash-pill {{ in_array($e->niveau, ['avertissement', 'critique'], true) ? 'is-late' : '' }}">{{ ucfirst($e->niveau ?? 'info') }}</span>
                                <span class="dash-list-main"><span>{{ $e->description }}</span><small>{{ $e->created_at->format('d/m/Y à H:i') }}{{ $e->ip ? ' · '.$e->ip : '' }}</small></span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
    </div>
    @elseif ($vue === 'tableaux')
        @include('statistiques._tableaux')
    @else
        @include('statistiques._ensemble', ['kpis' => $stats['kpis'], 'lienTableaux' => route('admin.plateforme', ['vue' => 'tableaux'])])
    @endif
    @include('tableau-de-bord._scripts')
@endsection
