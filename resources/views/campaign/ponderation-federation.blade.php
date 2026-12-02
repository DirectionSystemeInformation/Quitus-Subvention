@extends('layouts.dashboard', ['active' => 'campagnes'])

@section('title', 'Pondération : '.$allocation->federation->federation_name)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
@endpush

@php
    $federation = $allocation->federation;
    $renseignes = count(array_filter($allocation->criteres_scores ?? [], fn ($score) => $score !== null && $score !== ''));
    $anneeRapport = $campaign->annee_n1 - 1;
    $ficheBadge = $fiche ? match ($fiche->statut) {
        'soumise' => ['À vérifier', 'status-neutral'],
        'validee' => ['Validée', 'status-gain'],
        'a_corriger' => ['À corriger', 'status-loss'],
        default => [$fiche->libelleStatut(), 'status-muted'],
    } : null;
    $onglets = [
        'dossier-fiche' => ['Fiche', $anneeRapport],
        'dossier-rapport' => ['Rapport', $anneeRapport],
        'dossier-programme' => ['Programme', $campaign->annee_n1],
        'dossier-bilan' => ['Bilan', $anneeRapport],
        'dossier-historique' => ['Historique', null],
    ];
@endphp

@section('content')
    <div class="campaign-workspace ponderation-page">
        <nav class="breadcrumb" aria-label="Fil d’Ariane">
            <a href="{{ route('campagnes.index') }}">Campagnes</a><span class="breadcrumb-separator">/</span>
            <a href="{{ route('campagnes.show', $campaign) }}#ponderation">{{ $campaign->annee_n1 }} · Pondération</a><span class="breadcrumb-separator">/</span>
            <span aria-current="page">{{ $federation->federation_name }}</span>
        </nav>
        <x-page-heading :title="$federation->federation_name" eyebrow="Pondération · campagne {{ $campaign->annee_n1 }}"
            description="Notez chaque critère sur son barème en vous appuyant sur le dossier de la fédération, consultable à droite. Le total et la catégorie se mettent à jour pendant la saisie ; l’enregistrement vous ramène à la liste des fédérations." />

        <div class="ponderation-layout">
            <div class="ponderation-main">
                @include('campaign.partials.propositions-banniere')
                @include('campaign.partials.score-form')
            </div>

            <aside class="ponderation-aside" aria-label="Score et dossier de la fédération">
                <div class="ponderation-score-card">
                    <div>
                        <p class="ponderation-aside-label">Score</p>
                        <p class="ponderation-score"><strong data-total-live>{{ 0 + ($allocation->score_total ?? 0) }}</strong> <span>/ {{ 0 + $pointsMax }}</span></p>
                    </div>
                    <div>
                        <p class="ponderation-aside-label">Catégorie prévisionnelle</p>
                        <p class="ponderation-categorie" data-categorie-live data-paliers='@json($paliers)'>{{ $allocation->categorie_ajustee && $allocation->score_total > 0 ? $allocation->categorie_ajustee : 'Non classée' }}</p>
                    </div>
                    <p class="ponderation-propose">Propositions : <strong>{{ \App\Support\PropositionPonderation::nb($propositions['total']) }} / {{ 0 + $pointsMax }}</strong></p>
                    <p @class(['ponderation-progress', 'is-complete' => $renseignes === count($criteres)]) data-filled-live>{{ $renseignes }} / {{ count($criteres) }} critères renseignés</p>
                    <p class="ponderation-arrete">Arrêté n° {{ $federation->arrete_numero ?: 'non renseigné' }}{{ $federation->arrete_date ? ' du '.$federation->arrete_date->format('d/m/Y') : '' }}</p>
                </div>

                <section class="ponderation-dossier" aria-labelledby="dossier-titre" data-dossier>
                    <div class="dossier-titre-ligne">
                        <h2 id="dossier-titre" class="ponderation-aside-label">Dossier de la fédération</h2>
                        <a href="{{ route('campagnes.dossier.pdf', [$campaign, $allocation]) }}" class="dossier-pdf"><x-ui-icon name="download" /> Dossier complet (PDF)</a>
                    </div>
                    <div class="dossier-onglets" role="tablist" aria-label="Pièces du dossier">
                        @foreach ($onglets as $id => [$libelle, $annee])
                            <button type="button" class="dossier-onglet" role="tab" id="{{ $id }}-onglet" aria-controls="{{ $id }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @if (! $loop->first) tabindex="-1" @endif @if ($annee) title="{{ $libelle }} {{ $annee }}" @endif>{{ $libelle }}</button>
                        @endforeach
                    </div>

                    <div class="dossier-panneau" role="tabpanel" id="dossier-fiche" aria-labelledby="dossier-fiche-onglet" tabindex="0">
                        <div class="dossier-entete">
                            <h3>Fiche de renseignement {{ $anneeRapport }}</h3>
                            @if ($fiche)<span class="status-badge {{ $ficheBadge[1] }}">{{ $ficheBadge[0] }}</span>@endif
                        </div>
                        @if ($fiche)
                            <p class="dossier-meta">{{ $fiche->phraseStatut() }}</p>
                            @include('fiche.partials.resume', ['fiche' => $fiche])
                            <div class="dossier-actions">
                                <a href="{{ role_route('fiches.show', $fiche) }}" target="_blank" rel="noopener">Ouvrir la fiche</a>
                                <a href="{{ role_route('fiches.pdf', $fiche) }}" target="_blank" rel="noopener">PDF</a>
                            </div>
                        @elseif ($ficheEnCours)
                            <p class="dossier-vide">La fédération a commencé sa fiche {{ $anneeRapport }} mais ne l’a pas encore transmise à la DSHN.</p>
                        @else
                            <p class="dossier-vide">Aucune fiche de renseignement {{ $anneeRapport }} n’a été transmise par la fédération.</p>
                        @endif
                    </div>

                    @foreach (['dossier-rapport' => [$rapport, $anneeRapport], 'dossier-programme' => [$programme, $campaign->annee_n1]] as $id => [$document, $annee])
                        <div class="dossier-panneau" role="tabpanel" id="{{ $id }}" aria-labelledby="{{ $id }}-onglet" tabindex="0" hidden>
                            <div class="dossier-entete">
                                <h3>{{ $id === 'dossier-rapport' ? 'Rapport d’activité' : 'Programme d’activités budgétisé' }} {{ $annee }}</h3>
                                @if ($document)<x-status-badge :status="$document->status" />@endif
                            </div>
                            @if ($document)
                                @include('campaign.partials.dossier-lignes', ['document' => $document])
                                <div class="dossier-actions">
                                    <a href="{{ route('activity-form.show', $document) }}" target="_blank" rel="noopener">Ouvrir le document</a>
                                </div>
                            @elseif ($id === 'dossier-rapport')
                                <p class="dossier-vide">Aucun rapport d’activité {{ $annee }} transmis : fédération entrée sans quitus {{ $annee }}.</p>
                            @else
                                <p class="dossier-vide">Aucun programme budgétisé {{ $annee }} transmis.</p>
                            @endif
                        </div>
                    @endforeach

                    <div class="dossier-panneau" role="tabpanel" id="dossier-bilan" aria-labelledby="dossier-bilan-onglet" tabindex="0" hidden>
                        <div class="dossier-entete"><h3>Prévu / réalisé {{ $anneeRapport }}</h3></div>
                        @if ($bilan)
                            @include('bilan.prevu-realise', ['bilan' => $bilan, 'compact' => true])
                            @if ($rapport)
                                <div class="dossier-actions"><a href="{{ route('activity-form.show', $rapport) }}#recordBilan" target="_blank" rel="noopener">Bilan détaillé</a></div>
                            @endif
                        @else
                            <p class="dossier-vide">Pas de programme réaménagé {{ $anneeRapport }} avec quitus délivré : aucun bilan prévu / réalisé.</p>
                        @endif
                    </div>

                    <div class="dossier-panneau" role="tabpanel" id="dossier-historique" aria-labelledby="dossier-historique-onglet" tabindex="0" hidden>
                        <div class="dossier-entete"><h3>Évolution sur les dernières campagnes</h3></div>
                        @include('evolution.bloc', ['evolution' => $evolution, 'compact' => true])
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset_versionne('js/campaign-workspace.js') }}"></script>
    <script src="{{ asset_versionne('js/ponderation-propositions.js') }}"></script>
    <script src="{{ asset_versionne('js/ponderation-dossier.js') }}"></script>
@endpush
