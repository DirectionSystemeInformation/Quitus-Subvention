@extends('layouts.dashboard', ['active' => 'dshn-dashboard'])
@section('title', 'Tableau de bord')
@push('styles')<link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">@endpush
@use('App\Support\TableauDeBord')
@section('content')
    <x-page-heading title="Tableau de bord" eyebrow="Vue d’ensemble" :description="'Bonjour '.auth()->user()->name.'. Vue nationale : toutes fédérations, tous exercices.'" />

    @if (($sauvegarde ?? null) && ($alerteSauvegarde = \App\Support\Sauvegarde::messageAlerte($sauvegarde)))
        <div @class(['notice', 'dash-alerte-sauvegarde', 'notice-error' => $sauvegarde['alerte'] === 'echec', 'notice-warning' => $sauvegarde['alerte'] !== 'echec']) role="alert">
            <span><strong>Sauvegardes :</strong> {{ $alerteSauvegarde }}</span>
            <a class="btn" href="{{ route('admin.sauvegardes.index') }}"><x-ui-icon name="database" /> Voir les sauvegardes</a>
        </div>
    @endif

    @php $nextItem = $actionItems->first(); @endphp
    @if ($nextItem)
        <section class="platform-feature" aria-labelledby="priorityTitle">
            <div><p class="platform-eyebrow">Le dossier en attente depuis le plus longtemps</p><h2 id="priorityTitle">{{ $nextItem['federation'] }}</h2><p>{{ $nextItem['type'] }} · En attente depuis {{ $attente = (int) $nextItem['since']->diffInDays(now()) }} jour{{ $attente > 1 ? 's' : '' }}.</p></div>
            <a class="btn" href="{{ $nextItem['url'] }}">Examiner le dossier <x-ui-icon name="arrow" /></a>
        </section>
    @endif

    @include('dshn.partials.federations-a-suivre')

    @include('tableau-de-bord._kpis', ['kpis' => $tdb['kpis']])

    <div class="dash-grid">
        <section class="dash-card span-7" aria-labelledby="attentionTitle">
            <div class="dash-card-header"><h2 id="attentionTitle">À votre attention</h2><span class="dash-card-links"><a href="{{ role_route('reports.index') }}">Rapports</a><a href="{{ role_route('programmes.index') }}">Programmes</a></span></div>
            <div class="dash-card-body">
                @if ($actionItems->isEmpty())
                    <div class="dash-empty"><i class="bi bi-check2-all" aria-hidden="true"></i>Votre file est à jour.</div>
                @else
                    <ul class="dash-list">
                        @foreach ($actionItems->take(6) as $item)
                            @php $jours = (int) $item['since']->diffInDays(now()); @endphp
                            <li>
                                <span class="dash-initials" aria-hidden="true">{{ TableauDeBord::initiales($item['federation']) }}</span>
                                <span class="dash-list-main"><a href="{{ $item['url'] }}">{{ $item['federation'] }}</a><small>{{ $item['type'] }} · transmis le {{ $item['since']->format('d/m/Y') }}</small></span>
                                <span class="dash-pill {{ $jours > 15 ? 'is-late' : '' }}">{{ $jours }} j</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
        <section class="dash-card span-5" aria-labelledby="documentsTitle">
            <div class="dash-card-header"><h2 id="documentsTitle">Documents par statut</h2><small>Rapports et programmes</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_documents', 'type' => 'doughnut', 'd' => $tdb['documents'], 'serie' => 'Documents', 'hauteur' => 250, 'couleurs' => ['#d4a900', '#007a3d', '#c8191c']])</div>
        </section>

        <section class="dash-card span-7" aria-labelledby="moisTitle">
            <div class="dash-card-header"><h2 id="moisTitle">Activités validées par la DGF en {{ $tdb['mois']['annee'] }}</h2><small>Par mois de validation</small></div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_mois', 'type' => 'bar', 'd' => $tdb['mois'], 'serie' => 'Activités validées', 'hauteur' => 250])</div>
        </section>
        <section class="dash-card span-5" aria-labelledby="campagnesTitle">
            <div class="dash-card-header"><h2 id="campagnesTitle">Campagnes de subvention</h2><a href="{{ route('campagnes.index') }}">Toutes</a></div>
            <div class="dash-card-body">
                @forelse ($tdb['campagnes'] as $c)
                    <div class="dash-campaign {{ $c['campagne']->statut === 'termine' ? 'is-done' : '' }}">
                        <div class="dash-campaign-top"><a href="{{ route('campagnes.show', $c['campagne']) }}">Campagne {{ $c['campagne']->annee_n1 }}</a><span>{{ $c['campagne']->statut === 'termine' ? 'Terminée' : 'Étape '.$c['campagne']->etape.' : '.$c['campagne']->etapeLabel() }}</span></div>
                        <div class="dash-progress" role="progressbar" aria-valuenow="{{ $c['progression'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Avancement de la campagne {{ $c['campagne']->annee_n1 }}"><span style="width: {{ max(4, $c['progression']) }}%"></span></div>
                        <div class="dash-campaign-meta"><span><strong>{{ $c['campagne']->allocations_count }}</strong> fédération{{ $c['campagne']->allocations_count > 1 ? 's' : '' }}</span>@if ($c['montant'] > 0)<span><strong>{{ TableauDeBord::fcfaCourt($c['montant']) }}</strong> alloués</span>@endif @if ($c['campagne']->etape >= 11)<span><strong>{{ $c['quitus'] }}</strong> quitus délivré{{ $c['quitus'] > 1 ? 's' : '' }}</span>@endif</div>
                    </div>
                @empty
                    <div class="dash-empty"><i class="bi bi-flag" aria-hidden="true"></i>Aucune campagne créée.</div>
                @endforelse
            </div>
        </section>

        @php($voirJournal = ! auth()->user()->isAdminMetier())
        <section @class(['dash-card', 'span-5' => $voirJournal, 'span-12' => ! $voirJournal]) aria-labelledby="categoriesTitle">
            <div class="dash-card-header"><h2 id="categoriesTitle">Fédérations par catégorie</h2>@if ($tdb['categories']['campagne'])<small>Campagne {{ $tdb['categories']['campagne'] }}</small>@endif</div>
            <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => 'g_categories', 'type' => 'bar', 'd' => $tdb['categories'], 'serie' => 'Fédérations', 'hauteur' => 250, 'couleurs' => $tdb['categories']['couleurs']])</div>
        </section>
        @if ($voirJournal)
        <section class="dash-card span-7" aria-labelledby="journalTitle">
            <div class="dash-card-header"><h2 id="journalTitle">Activité récente</h2>@if ($tdb['journalUrl'])<a href="{{ $tdb['journalUrl'] }}">Journal complet</a>@endif</div>
            <div class="dash-card-body">
                <ul class="dash-list dash-timeline">
                    @forelse ($tdb['journal'] as $log)
                        <li><time datetime="{{ $log->created_at->toIso8601String() }}">{{ TableauDeBord::depuis($log->created_at) }}</time><p><strong>{{ $log->causer_name ?? 'Système' }}</strong> {{ $log->description }}</p></li>
                    @empty
                        <li><p>Aucune action enregistrée.</p></li>
                    @endforelse
                </ul>
            </div>
        </section>
        @endif
    </div>

    @include('tableau-de-bord._scripts')
@endsection
