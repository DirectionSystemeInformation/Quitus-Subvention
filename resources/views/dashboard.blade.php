@extends('layouts.dashboard', ['active' => 'dashboard'])
@section('title', 'Mon dossier')
@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/federation-dashboard.css') }}">
@endpush
@section('content')
    @php
        $user = auth()->user();
        $dossier = \App\Support\FederationDossier::forUser($user, request('annee'));
        extract($dossier);
        $tdb = \App\Support\TableauDeBord::pourFederation($user, $rapportYear, $activities);
    @endphp
    <header class="page-header dossier-header">
        <div><p class="dossier-eyebrow">{{ $user->federation_name }}</p><h1>Mon dossier : Campagne {{ $programmeYear }}</h1><p>{{ $rapportRequis ? 'Rapport '.$rapportYear.' et programme '.$programmeYear : 'Programme '.$programmeYear.' (pas de rapport '.$rapportYear.' à fournir)' }}</p></div>
        <form method="GET" action="{{ route('dashboard') }}" class="dossier-year">
            <label for="dossierYear">Campagne</label>
            <select id="dossierYear" name="annee" class="form-select">
                @foreach ($availableYears as $availableYear)<option value="{{ $availableYear }}" @selected((int) $availableYear === $programmeYear)>{{ $availableYear }}</option>@endforeach
            </select>
            <button class="btn" type="submit">Afficher</button>
        </form>
    </header>
    <section class="card dossier-next tone-{{ $state['tone'] }}" aria-labelledby="nextActionTitle">
        <div>
            <p class="dossier-eyebrow">{{ $state['tone'] === 'complete' ? 'Dossier abouti' : ($state['tone'] === 'waiting' ? 'Suivi du dossier' : 'Votre prochaine action') }}</p>
            <h2 id="nextActionTitle">{{ $state['title'] }}</h2>
            <p>{{ $state['detail'] }}</p>
            @if ($allocation && $adjustmentOpen && $allocation->montant_final !== null)
                <p class="dossier-amount">Montant alloué : <strong>{{ number_format((float) $allocation->montant_final, 0, ',', ' ') }} FCFA</strong></p>
            @endif
        </div>
        <a href="{{ $state['url'] }}" class="btn primary">{{ $state['action'] }}</a>
    </section>
    <ol class="dossier-progress" aria-label="Progression du dossier">
        @foreach ($steps as $step)
            <li class="dossier-progress-step tone-{{ $step['tone'] }}" @if ($loop->iteration === $state['step']) aria-current="step" @endif>
                <span class="dossier-step-number" aria-hidden="true">{{ $step['tone'] === 'complete' ? '✓' : $loop->iteration }}</span>
                <div><strong>{{ $step['label'] }}</strong>@if ($step['year'])<span class="dossier-step-year">{{ $step['year'] }}</span>@endif<span class="dossier-step-state">{{ $step['status'] }}</span></div>
            </li>
        @endforeach
    </ol>
    @if ($lastEvent)
        <p class="dossier-event"><strong>Dernière mise à jour</strong> · {{ $lastEvent['date']->format('d/m/Y à H:i') }} : @if ($lastEvent['url'])<a href="{{ $lastEvent['url'] }}">{{ $lastEvent['label'] }}</a>@else{{ $lastEvent['label'] }}@endif</p>
    @endif
    @include('tableau-de-bord._kpis', ['kpis' => $tdb['kpis']])
    @php
        // Seuls les graphiques qui ont des données sont affichés : en début d'exercice,
        // une seule ligne remplace trois cartes « Pas encore de données ».
        $graphiques = collect([
            ['id' => 'g_statuts', 'titre' => 'Mes activités '.$rapportYear, 'lien' => $activitiesUrl, 'note' => null, 'type' => 'doughnut', 'd' => $tdb['statuts'], 'serie' => 'Activités', 'monnaie' => false, 'couleurs' => ['#007a3d', '#1d5aa6', '#88968f', '#c8191c']],
            ['id' => 'g_axes', 'titre' => 'Montants validés par axe', 'lien' => null, 'note' => $rapportYear, 'type' => 'bar', 'd' => $tdb['axes'], 'serie' => 'Montant validé', 'monnaie' => true, 'couleurs' => ['#007a3d', '#d4a900', '#c8191c']],
            ['id' => 'g_subventions', 'titre' => 'Subventions obtenues', 'lien' => null, 'note' => 'Par campagne', 'type' => 'bar', 'd' => $tdb['subventions'], 'serie' => 'Subvention', 'monnaie' => true, 'couleurs' => null],
        ])->filter(fn ($g) => ! empty($g['d']['labels']) && array_sum($g['d']['valeurs']) > 0)->values();
        $largeur = ['span-12', 'span-12', 'span-6', 'span-4'][$graphiques->count()];
    @endphp
    @if ($graphiques->isEmpty())
        <p class="dash-empty-line"><i class="bi bi-bar-chart" aria-hidden="true"></i> Vos graphiques (activités, montants validés, subventions) apparaîtront dès vos premières activités validées.</p>
    @else
        <div class="dash-grid">
            @foreach ($graphiques as $g)
                <section class="dash-card {{ $largeur }}" aria-labelledby="{{ $g['id'] }}Title">
                    <div class="dash-card-header"><h2 id="{{ $g['id'] }}Title">{{ $g['titre'] }}</h2>@if ($g['lien'])<a href="{{ $g['lien'] }}">Gérer</a>@else<small>{{ $g['note'] }}</small>@endif</div>
                    <div class="dash-card-body">@include('tableau-de-bord._graphique', ['id' => $g['id'], 'type' => $g['type'], 'd' => $g['d'], 'serie' => $g['serie'], 'hauteur' => 230, 'monnaie' => $g['monnaie'], 'couleurs' => $g['couleurs']])</div>
                </section>
            @endforeach
        </div>
    @endif
    <div class="dossier-section-heading"><h2>Les documents de mon dossier</h2><a href="{{ $documentsUrl }}">Tous mes documents</a></div>
    <div class="dossier-documents">
        @php
            $documentCards = [
                ['title' => 'Rapport d’activité '.$rapportYear, 'report' => $rapport, 'help' => 'Constitué automatiquement à partir de vos activités validées par la DGF.', 'edit' => $activitiesUrl, 'action' => 'Gérer mes activités',
                    'nonRequis' => ! $rapportRequis && ! $rapport ? 'Pas de quitus '.$rapportYear.' : aucun rapport n’est demandé pour cette campagne. Il se constituera à partir des activités que vous justifierez après votre quitus.' : null],
                ['title' => 'Programme budgétisé '.$programmeYear, 'report' => $programme, 'help' => $programmeOuvert || $programme ? 'Les activités prévues et leur budget, à soumettre à la DSHN.' : 'Les activités prévues et leur budget, à soumettre à la DSHN. La saisie du programme '.$programmeYear.' n’est pas ouverte pour le moment.', 'edit' => $programmeOuvert ? $programmeUrl : null, 'action' => $programme ? 'Reprendre le programme' : 'Préparer le programme'],
            ];
            if ($adjustmentOpen || $reamenage) $documentCards[] = ['title' => 'Programme réaménagé '.$programmeYear, 'report' => $reamenage,
                'help' => 'Le programme adapté au montant retenu après l’arbitrage.'.($reamenageOuvert ? '' : ' Il se saisit pendant la session de dépôt fixée par la DSHN.'),
                'edit' => $reamenageOuvert ? $reamenageUrl : null, 'action' => 'Préparer le programme réaménagé'];
        @endphp
        @foreach ($documentCards as $document)
            <article class="card dossier-document">
                <h3>{{ $document['title'] }}</h3>
                @if ($document['nonRequis'] ?? null)
                    <x-status-badge status="manquant" label="Non requis" />
                    <p>{{ $document['nonRequis'] }}</p>
                @else
                <x-status-badge :status="$document['report']?->status ?? 'manquant'" />
                <p>{{ $document['help'] }}</p>
                @if ($document['report']?->status === 'rejete' && $document['report']->rejection_reason)<p class="dossier-rejection"><strong>À corriger :</strong> {{ $document['report']->rejection_reason }}</p>@endif
                <div class="btn-group">
                    @if ($document['report'])<a class="btn" href="{{ route('activity-form.show', $document['report']) }}">Consulter</a>@endif
                    @if ($document['report']?->status !== 'valide' && $document['edit'])<a class="btn primary" href="{{ $document['edit'] }}">{{ $document['action'] }}</a>@endif
                </div>
                @endif
            </article>
        @endforeach
    </div>
    {{-- Historique : seulement s'il y a des documents (les cartes ci-dessus montrent déjà leur état). --}}
    @if ($reports->isNotEmpty())
    <section class="card" aria-labelledby="archiveTitle">
        <h2 class="card-title" id="archiveTitle">Historique des documents</h2>
            <div class="table-responsive"><table class="market-table"><thead><tr><th scope="col">Document</th><th scope="col">Année</th><th scope="col">Statut</th><th scope="col">Mis à jour le</th><th scope="col">Action</th></tr></thead><tbody>
                @foreach ($reports as $archivedReport)
                    <tr><td>{{ $archivedReport->typeLabel() }}</td><td>{{ $archivedReport->year }}</td><td><x-status-badge :status="$archivedReport->status" /></td><td>{{ $archivedReport->updated_at->format('d/m/Y') }}</td><td><a class="security-btn" href="{{ route('activity-form.show', $archivedReport) }}">Consulter</a></td></tr>
                @endforeach
            </tbody></table></div>
    </section>
    @endif
    @include('tableau-de-bord._scripts')
@endsection
