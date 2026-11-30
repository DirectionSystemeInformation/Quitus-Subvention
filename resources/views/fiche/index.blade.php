@extends('layouts.dashboard', ['active' => 'fiche'])

@section('title', 'Fiche de renseignement '.$annee)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/fiche-renseignement.css') }}">
@endpush

@php
    $statut = $fiche->exists ? $fiche->statut : null;
    $ton = match ($statut) { 'validee' => 'status-gain', 'soumise' => 'status-neutral', 'a_corriger' => 'status-loss', default => 'status-muted' };
@endphp

@section('content')
<div class="creation-ui fiche-page">
    <x-creation-heading title="Fiche de renseignement" eyebrow="Évaluation annuelle d’exécution"
        description="Bilan de l’exécution de votre programme d’activités : activités, financements, performances et gouvernance. La DSHN la vérifie et peut la compléter.">
        <div class="fiche-entete-actions">
            @if ($fiche->exists)<a class="btn" href="{{ route('fiche.pdf', $annee) }}"><x-ui-icon name="download" /> PDF</a>@endif
            <form method="GET" action="{{ route('fiche.index') }}" class="fiche-annee">
                <label for="ficheAnnee">Année</label>
                <select id="ficheAnnee" name="annee" class="form-select" data-envoi-auto>
                    @foreach ($annees as $choix)<option value="{{ $choix }}" @selected($choix === $annee)>{{ $choix }}</option>@endforeach
                </select>
                <noscript><button type="submit" class="btn">Afficher</button></noscript>
            </form>
        </div>
    </x-creation-heading>

    <div class="fiche-etat">
        <span class="status-badge {{ $ton }}">{{ $statut ? $fiche->libelleStatut() : 'Non commencée' }}</span>
        @if ($statut === 'soumise')
            <span>Soumise le {{ $fiche->submitted_at?->format('d/m/Y') }} : la DSHN la vérifie.</span>
        @elseif ($statut === 'validee')
            <span>Validée par la DSHN le {{ $fiche->validated_at?->format('d/m/Y') }}.</span>
        @elseif ($fiche->exists && $fiche->updated_at)
            <span>Enregistrée le {{ $fiche->updated_at->format('d/m/Y à H:i') }}.</span>
        @endif
    </div>
    @if ($statut === 'a_corriger' && $fiche->motif_correction)
        <div class="notice notice-error" role="alert"><strong>Correction demandée par la DSHN :</strong> « {{ $fiche->motif_correction }} »</div>
    @endif

    <div class="fiche-layout">
        <form method="POST" action="{{ route('fiche.save', $annee) }}" class="fiche-form" id="ficheForm" data-fiche novalidate
            data-confirm="Soumettre la fiche de renseignement {{ $annee }} à la DSHN ? Vous ne pourrez plus la modifier, sauf si la DSHN demande une correction." data-confirm-label="Soumettre">
            @csrf
            @method('PUT')
            @include('fiche.partials.formulaire', ['lecture' => ! $modifiable])

            @if ($modifiable)
                <div class="creation-actions fiche-actions-bas">
                    <p>Enregistrez votre saisie à tout moment ; soumettez la fiche quand elle est complète.</p>
                    <div class="btn-group">
                        <button type="submit" name="intent" value="draft" class="btn" data-skip-confirm>Enregistrer le brouillon</button>
                        <button type="submit" name="intent" value="submit" class="btn primary">Soumettre à la DSHN</button>
                    </div>
                </div>
            @else
                <p class="fiche-lecture">{{ $fiche->phraseStatut() }} : consultation seule. La DSHN peut encore la modifier.</p>
            @endif
        </form>

        <aside class="fiche-aside" aria-label="Synthèse de la fiche">
            @include('fiche.partials.synthese')
            @if ($modifiable)
                <div class="fiche-aside-actions">
                    <button type="submit" form="ficheForm" name="intent" value="draft" class="btn" data-skip-confirm>Enregistrer le brouillon</button>
                    <button type="submit" form="ficheForm" name="intent" value="submit" class="btn primary">Soumettre à la DSHN</button>
                </div>
            @endif
        </aside>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset_versionne('js/fiche-renseignement.js') }}"></script>
@endpush
