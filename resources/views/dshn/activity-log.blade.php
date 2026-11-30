@extends('layouts.dashboard', ['active' => 'activity-log'])

@section('title', 'Journal d’activité')

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/journal.css') }}">
@endpush

@php
    $icones = [
        'created' => '<path d="M12 5v14M5 12h14"/>',
        'validated' => '<polyline points="20 6 9 17 4 12"/>',
        'rejected' => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-1"/>',
        'updated' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'deleted' => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/>',
    ];
    $jour = function (string $date) {
        $d = \Illuminate\Support\Carbon::parse($date);

        return match (true) {
            $d->isToday() => 'Aujourd’hui',
            $d->isYesterday() => 'Hier',
            default => ucfirst($d->locale('fr')->translatedFormat('l j F Y')),
        };
    };
    $periodes = ['jour' => 'Aujourd’hui', '7' => '7 jours', '30' => '30 jours', '90' => '3 mois', 'tout' => 'Tout'];
    $filtresActifs = $filtres['profil'] || $filtres['action'] || $filtres['q'] !== '';
    $total = $compteurs->sum();
@endphp

@section('content')
    <x-page-heading title="Journal d’activité" eyebrow="Traçabilité"
        description="Toutes les actions enregistrées sur la plateforme : qui a fait quoi, quand, et sur quel dossier.">
        <a class="btn" href="{{ role_route('activity-log.export', request()->query()) }}"><x-ui-icon name="download" /> Exporter (Excel)</a>
    </x-page-heading>

    <form method="GET" action="{{ role_route('activity-log.index') }}" class="card journal-filtres" role="search">
        <div class="journal-periodes" role="group" aria-label="Période">
            @foreach ($periodes as $cle => $libelle)
                <a href="{{ role_route('activity-log.index', array_filter(['periode' => (string) $cle, 'profil' => $filtres['profil'], 'action' => $filtres['action'], 'q' => $filtres['q'] ?: null])) }}" @class(['journal-periode', 'is-active' => $filtres['periode'] === (string) $cle])>{{ $libelle }}</a>
            @endforeach
        </div>
        <div class="journal-champs">
            <div class="form-group"><label class="form-label" for="jDu">Du</label><input id="jDu" type="date" name="du" class="form-input" value="{{ $filtres['du']->format('Y-m-d') }}"></div>
            <div class="form-group"><label class="form-label" for="jAu">Au</label><input id="jAu" type="date" name="au" class="form-input" value="{{ $filtres['au']->format('Y-m-d') }}"></div>
            <div class="form-group">
                <label class="form-label" for="jProfil">Profil de l’acteur</label>
                <select id="jProfil" name="profil" class="form-select">
                    <option value="">Tous</option>
                    @foreach ($profils as $cle => $libelle)<option value="{{ $cle }}" @selected($filtres['profil'] === $cle)>{{ $libelle }}</option>@endforeach
                    <option value="systeme" @selected($filtres['profil'] === 'systeme')>Système</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="jAction">Action</label>
                <select id="jAction" name="action" class="form-select">
                    <option value="">Toutes</option>
                    @foreach ($actions as $cle => $libelle)<option value="{{ $cle }}" @selected($filtres['action'] === $cle)>{{ $libelle }}</option>@endforeach
                </select>
            </div>
            <div class="form-group journal-recherche"><label class="form-label" for="jQ">Recherche</label><input id="jQ" type="search" name="q" class="form-input" value="{{ $filtres['q'] }}" placeholder="Fédération, agent, mot de la description…"></div>
            <div class="journal-boutons">
                <button type="submit" class="btn primary">Filtrer</button>
                @if ($filtresActifs || (string) $filtres['periode'] !== '30')<a href="{{ role_route('activity-log.index') }}" class="btn">Réinitialiser</a>@endif
            </div>
        </div>
    </form>

    <div class="journal-compteurs" aria-label="Actions de la période">
        <div class="is-total"><strong>{{ $total }}</strong><span>action{{ $total > 1 ? 's' : '' }} du {{ $filtres['du']->format('d/m/Y') }} au {{ $filtres['au']->format('d/m/Y') }}</span></div>
        @foreach ($actions as $cle => $libelle)
            <a href="{{ role_route('activity-log.index', array_filter(['du' => $filtres['du']->format('Y-m-d'), 'au' => $filtres['au']->format('Y-m-d'), 'profil' => $filtres['profil'], 'action' => $filtres['action'] === $cle ? null : $cle, 'q' => $filtres['q'] ?: null])) }}" @class(['journal-compteur', 'is-'.$cle, 'is-active' => $filtres['action'] === $cle])>
                <strong>{{ (int) $compteurs->get($cle, 0) }}</strong><span>{{ $libelle }}</span>
            </a>
        @endforeach
    </div>

    <section class="card journal" aria-label="Actions">
        @if ($logs->isEmpty())
            <x-empty-state icon="clock" title="Aucune action pour ces critères." description="Élargissez la période ou retirez un filtre." />
        @else
            @foreach ($parJour as $date => $entrees)
                <h2 class="journal-jour">{{ $jour($date) }} <span>{{ $entrees->count() }}</span></h2>
                <ol class="journal-liste">
                    @foreach ($entrees as $log)
                        <li class="journal-entree">
                            <time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('H:i') }}</time>
                            <span class="journal-icone is-{{ $log->action }}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $icones[$log->action] ?? $icones['updated'] !!}</svg></span>
                            <div class="journal-texte">
                                <p><strong>{{ $log->causer_name ?? 'Système' }}</strong> {{ $log->description }}</p>
                                <p class="journal-meta">
                                    @if ($log->causer)<span class="journal-profil">{{ \App\Support\PlatformNavigation::roleLabel($log->causer) }}</span>@endif
                                    <span>{{ $actions[$log->action] ?? $log->action }}</span>
                                    @if ($log->subject_name)<span>· {{ $log->subject_name }}</span>@endif
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endforeach
            @if ($logs->hasPages())<div class="platform-pagination">{{ $logs->links() }}</div>@endif
        @endif
    </section>
@endsection
