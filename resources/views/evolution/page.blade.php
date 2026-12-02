{{-- Historique d'une fédération en page complète (sans JavaScript). Variables : $campaign, $allocation, $evolution. --}}
@extends('layouts.dashboard', ['active' => 'campagnes'])

@section('title', 'Historique : '.$allocation->federation->federation_name)

@section('content')
    <nav class="breadcrumb" aria-label="Fil d’Ariane">
        <a href="{{ route('campagnes.index') }}">Campagnes</a><span class="breadcrumb-separator">/</span>
        <a href="{{ route('campagnes.show', $campaign) }}">{{ $campaign->annee_n1 }}</a><span class="breadcrumb-separator">/</span>
        <span aria-current="page">Historique</span>
    </nav>
    <x-page-heading :title="$allocation->federation->federation_name" eyebrow="Historique · campagne {{ $campaign->annee_n1 }}"
        description="Score, subvention, réalisation et exécution de la fédération sur les dernières campagnes." />
    @include('evolution.carte', ['evolution' => $evolution, 'titre' => 'Évolution sur '.$evolution['lignes']->count().' campagnes'])
@endsection
