@extends('layouts.dashboard', ['active' => 'fiches'])

@section('title', 'Fiche '.$fiche->annee.' : '.$fiche->federation->federation_name)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/fiche-renseignement.css') }}">
@endpush

@php
    $ton = match ($fiche->statut) { 'validee' => 'status-gain', 'soumise' => 'status-neutral', 'a_corriger' => 'status-loss', default => 'status-muted' };
@endphp

@section('content')
<div class="creation-ui fiche-page">
    <nav class="breadcrumb" aria-label="Fil d’Ariane">
        <a href="{{ role_route('fiches.index', ['annee' => $fiche->annee]) }}">Fiches de renseignement {{ $fiche->annee }}</a><span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $fiche->federation->federation_name }}</span>
    </nav>
    <x-creation-heading :title="$fiche->federation->federation_name" eyebrow="Fiche de renseignement {{ $fiche->annee }}"
        description="Vérifiez la fiche transmise par la fédération. Vous pouvez corriger ou compléter un chiffre avant de la valider.">
        <a class="btn" href="{{ role_route('fiches.pdf', $fiche) }}"><x-ui-icon name="download" /> PDF</a>
    </x-creation-heading>

    <div class="fiche-etat">
        <span class="status-badge {{ $ton }}">{{ $fiche->libelleStatut() }}</span>
        @if ($fiche->submitted_at)<span>Soumise le {{ $fiche->submitted_at->format('d/m/Y') }}</span>@endif
        @if ($fiche->validated_at)<span>· validée le {{ $fiche->validated_at->format('d/m/Y') }}{{ $fiche->validatedBy ? ' par '.$fiche->validatedBy->name : '' }}</span>@endif
        @if ($fiche->updatedBy)<span>· dernière modification par {{ $fiche->updatedBy->name }}, le {{ $fiche->updated_at->format('d/m/Y à H:i') }}</span>@endif
    </div>
    @if ($fiche->statut === 'a_corriger' && $fiche->motif_correction)
        <div class="notice notice-warning">Correction demandée : « {{ $fiche->motif_correction }} »</div>
    @endif

    <div class="fiche-layout">
        <div class="fiche-colonne">
            <form method="POST" action="{{ role_route('fiches.update', $fiche) }}" class="fiche-form" id="ficheForm" data-fiche novalidate>
                @csrf
                @method('PUT')
                @include('fiche.partials.formulaire', ['lecture' => false])
                <div class="creation-actions fiche-actions-bas">
                    <p>Vos modifications sont enregistrées au nom de la DSHN et tracées dans le journal.</p>
                    <button type="submit" class="btn">Enregistrer les modifications</button>
                </div>
            </form>

            @if ($fiche->statut !== 'brouillon')
                <section class="fiche-decision" id="fiche-decision" aria-labelledby="ficheDecisionTitre">
                    <h2 id="ficheDecisionTitre">Décision</h2>
                    <div class="fiche-decision-actions">
                        @if ($fiche->statut !== 'validee')
                            <form method="POST" action="{{ role_route('fiches.validate', $fiche) }}" data-confirm="Valider la fiche de renseignement {{ $fiche->annee }} de {{ $fiche->federation->federation_name }} ?" data-confirm-label="Valider">
                                @csrf
                                <button type="submit" class="btn primary"><x-ui-icon name="check" /> Valider la fiche</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ role_route('fiches.correct', $fiche) }}" class="fiche-correction">
                            @csrf
                            <label class="form-label" for="ficheMotif">Demander une correction à la fédération</label>
                            <div class="fiche-correction-ligne">
                                <input id="ficheMotif" type="text" name="motif" class="form-input" maxlength="500" placeholder="Ex. Compléter les médailles par genre" required>
                                <button type="submit" class="btn danger">Demander la correction</button>
                            </div>
                        </form>
                    </div>
                </section>
            @endif
        </div>

        <aside class="fiche-aside" aria-label="Synthèse de la fiche">
            @include('fiche.partials.synthese')
            <div class="fiche-aside-actions">
                <button type="submit" form="ficheForm" class="btn">Enregistrer les modifications</button>
                @if ($fiche->statut !== 'brouillon')<a href="#fiche-decision" class="btn primary">Aller à la décision</a>@endif
            </div>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset_versionne('js/fiche-renseignement.js') }}"></script>
@endpush
