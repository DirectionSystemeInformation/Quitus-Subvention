@extends('layouts.dashboard', ['active' => 'campagnes'])

@section('title', 'Pondération : '.$allocation->federation->federation_name)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
@endpush

@php
    $federation = $allocation->federation;
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $renseignes = count(array_filter($allocation->criteres_scores ?? [], fn ($score) => $score !== null && $score !== ''));
@endphp

@section('content')
    <div class="campaign-workspace ponderation-page">
        <nav class="breadcrumb" aria-label="Fil d’Ariane">
            <a href="{{ route('campagnes.index') }}">Campagnes</a><span class="breadcrumb-separator">/</span>
            <a href="{{ route('campagnes.show', $campaign) }}#ponderation">{{ $campaign->annee_n1 }} · Pondération</a><span class="breadcrumb-separator">/</span>
            <span aria-current="page">{{ $federation->federation_name }}</span>
        </nav>
        <x-page-heading :title="$federation->federation_name" eyebrow="Pondération · campagne {{ $campaign->annee_n1 }}"
            description="Notez chaque critère sur son barème. Le total et la catégorie se mettent à jour pendant la saisie ; l’enregistrement vous ramène à la liste des fédérations." />

        <div class="ponderation-layout">
            <div class="ponderation-main">
                @include('campaign.partials.score-form')
            </div>

            <aside class="ponderation-aside" aria-label="Synthèse de la notation">
                <div class="ponderation-score-card">
                    <p class="ponderation-aside-label">Score</p>
                    <p class="ponderation-score"><strong data-total-live>{{ 0 + ($allocation->score_total ?? 0) }}</strong> <span>/ {{ 0 + $pointsMax }} points</span></p>
                    <p class="ponderation-aside-label">Catégorie prévisionnelle</p>
                    <p class="ponderation-categorie" data-categorie-live data-paliers='@json($paliers)'>{{ $allocation->categorie_ajustee && $allocation->score_total > 0 ? $allocation->categorie_ajustee : 'Non classée' }}</p>
                    <p @class(['ponderation-progress', 'is-complete' => $renseignes === count($criteres)]) data-filled-live>{{ $renseignes }} / {{ count($criteres) }} critères renseignés</p>
                </div>

                <div class="ponderation-docs">
                    <p class="ponderation-aside-label">Fédération</p>
                    <p class="ponderation-arrete">Arrêté n° {{ $federation->arrete_numero ?: 'non renseigné' }}{{ $federation->arrete_date ? ' du '.$federation->arrete_date->format('d/m/Y') : '' }}</p>
                    <p class="ponderation-aside-label">Documents de référence</p>
                    @forelse ($documents as $document)
                        <a href="{{ route('activity-form.show', $document) }}" class="ponderation-doc" target="_blank" rel="noopener">
                            <x-ui-icon name="file" />
                            <span><strong>{{ $document->typeLabel() }} {{ $document->year }}</strong><small>{{ $document->budget_lines_sum_montant !== null ? $fcfa($document->budget_lines_sum_montant) : '' }}</small></span>
                        </a>
                    @empty
                        <p class="ponderation-none">Aucun document transmis : fédération entrée sans rapport d’activité (pas de quitus {{ $campaign->annee_n1 - 1 }}).</p>
                    @endforelse
                </div>
            </aside>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset_versionne('js/campaign-workspace.js') }}"></script>
@endpush
