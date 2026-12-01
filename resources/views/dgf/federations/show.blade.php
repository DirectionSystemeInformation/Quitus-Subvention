@extends('layouts.dashboard', ['active' => 'dgf-federations'])

@section('title', $federation->federation_name.' · '.$annee)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/statistiques.css') }}">
@endpush

@php
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $allocation = $ligne['allocation'] ?? null;
    $budgetise = $ligne['budgetise'] ?? null;
    $reamenage = $ligne['reamenage'] ?? null;
@endphp

@section('content')
    <nav class="breadcrumb" aria-label="Fil d’Ariane"><a href="{{ route('dgf.federations.index', ['annee' => $annee]) }}">Fédérations et programmes {{ $annee }}</a><span class="breadcrumb-separator">/</span><span>{{ $federation->federation_name }}</span></nav>
    <x-page-heading :title="$federation->federation_name" eyebrow="Exercice {{ $annee }}" description="Programmes validés, quitus et justifications transmises à la DGF.">
        @include('statistiques._annee', ['route' => route('dgf.federations.show', $federation)])
    </x-page-heading>

    <div class="stats-cartes">
        <section class="stats-carte">
            <h2>Quitus</h2>
            @if ($allocation?->quitus_delivered_at)
                <p class="stats-carte-valeur">{{ $fcfa($allocation->montant_final) }}</p>
                <p>Délivré le {{ $allocation->quitus_delivered_at->format('d/m/Y') }} · réf. {{ $allocation->quitus_reference }}</p>
                <p>Pièces à déposer {{ \App\Support\Delais::libelle(\App\Support\Delais::joursPour($allocation)) }}.</p>
                <a class="btn btn-sm" href="{{ route('campagnes.quitus.download', [$allocation->campaign_id, $federation]) }}"><x-ui-icon name="download" /> Télécharger le quitus</a>
            @elseif ($allocation)
                <p class="stats-carte-valeur">{{ $allocation->montant_final ? $fcfa($allocation->montant_final) : '-' }}</p>
                <p>Quitus pas encore délivré.</p>
            @else
                <p class="stats-muted">Fédération non retenue pour la campagne {{ $annee }}.</p>
            @endif
        </section>
        <section class="stats-carte">
            <h2>Programme budgétisé</h2>
            @if ($budgetise)
                <p class="stats-carte-valeur">{{ $fcfa($budgetise->budget_lines_sum_montant) }}</p>
                <p>Validé{{ $budgetise->validated_at ? ' le '.$budgetise->validated_at->format('d/m/Y') : '' }} par la DSHN.</p>
                <a class="btn btn-sm" href="{{ route('activity-form.show', $budgetise) }}"><x-ui-icon name="eye" /> Consulter</a>
            @else
                <p class="stats-muted">Pas de programme budgétisé {{ $annee }} validé.</p>
            @endif
        </section>
        <section class="stats-carte">
            <h2>Programme réaménagé</h2>
            @if ($reamenage)
                <p class="stats-carte-valeur">{{ $fcfa($ligne['montant_prevu']) }}</p>
                <p>{{ $ligne['activites'] }} activité{{ $ligne['activites'] > 1 ? 's' : '' }} · {{ $ligne['validees'] }} justifiée{{ $ligne['validees'] > 1 ? 's' : '' }} et validée{{ $ligne['validees'] > 1 ? 's' : '' }} ({{ $fcfa($ligne['montant_valide']) }}).</p>
                <a class="btn btn-sm" href="{{ route('activity-form.show', $reamenage) }}"><x-ui-icon name="eye" /> Consulter</a>
            @else
                <p class="stats-muted">Pas de programme réaménagé {{ $annee }} validé.</p>
            @endif
        </section>
    </div>

    <section class="card" aria-labelledby="activitesTitre">
        <div class="card-header"><h2 class="card-title" id="activitesTitre">Activités du programme réaménagé et justifications</h2></div>
        @if ($lignesProgramme->isEmpty())
            <x-empty-state icon="list" title="Aucune activité à afficher." :compact="true" />
        @else
            <div class="table-responsive">
                <table class="market-table stats-table">
                    <thead>
                        <tr><th scope="col">Activité</th><th scope="col">Période prévue</th><th scope="col" class="is-amount">Prévu</th><th scope="col" class="is-amount">Réalisé</th><th scope="col">Justification</th><th scope="col"><span class="sr-only">Action</span></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($lignesProgramme as $l)
                            @php
                                $j = $l->justification;
                                [$etat, $ton] = match ($j?->status) {
                                    'valide' => ['Validée', 'status-gain'],
                                    'soumis' => ['À examiner', 'status-neutral'],
                                    'rejete' => ['Rejetée', 'status-loss'],
                                    'brouillon' => ['Brouillon (fédération)', 'status-muted'],
                                    default => ['Non transmise', 'status-muted'],
                                };
                            @endphp
                            <tr>
                                <td><strong>{{ $l->designation ?: $l->sous_axe_label }}</strong><small class="stats-sous">{{ $l->sous_axe_code }} · {{ $l->sous_axe_label }}</small></td>
                                <td>{{ $l->periode() ?? '-' }}</td>
                                <td class="is-amount">{{ $fcfa($l->montant) }}</td>
                                <td class="is-amount">{{ $j && $j->montant !== null && $j->status !== 'brouillon' ? $fcfa($j->montant) : '-' }}</td>
                                <td><span class="status-badge {{ $ton }}">{{ $etat }}</span>@if ($j?->submitted_at && $j->status !== 'brouillon')<small class="stats-sous">transmise le {{ $j->submitted_at->format('d/m/Y') }}</small>@endif</td>
                                <td class="stats-action">@if ($j && $j->status !== 'brouillon')<a class="btn btn-sm {{ $j->status === 'soumis' ? 'primary' : '' }}" href="{{ route('dgf.activities.show', $j) }}">{{ $j->status === 'soumis' ? 'Examiner' : 'Consulter' }}</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($horsProgramme)
            <p class="stats-note">{{ $horsProgramme }} activité{{ $horsProgramme > 1 ? 's' : '' }} déclarée{{ $horsProgramme > 1 ? 's' : '' }} avant la règle « programme réaménagé » pour {{ $annee }} : consultable{{ $horsProgramme > 1 ? 's' : '' }} dans <a href="{{ route('dgf.activities.index', ['federation' => $federation->id, 'annee' => $annee, 'statut' => 'valide']) }}">la liste des activités</a>.</p>
        @endif
    </section>
@endsection
