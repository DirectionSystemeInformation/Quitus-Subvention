@extends('layouts.dashboard', ['active' => 'securite'])
@section('title', 'Journal de sécurité')
@use('App\Models\SecurityEvent')
@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/journal.css') }}">
@endpush
@section('content')
    <x-page-heading title="Journal de sécurité" eyebrow="Administration"
        description="Connexions, échecs, blocages, accès refusés et changements de droits sur les deux portails. Les événements sont conservés un an.">
        <a class="btn" href="{{ route('admin.securite.export', request()->query()) }}"><x-ui-icon name="download" /> Exporter (Excel)</a>
    </x-page-heading>

    @include('tableau-de-bord._kpis', ['kpis' => [
        ['Alertes critiques (24 h)', $synthese['critiques'], 'bi-shield-exclamation', 'red', route('admin.securite.index', ['niveau' => 'critique'])],
        ['Connexions échouées (24 h)', $synthese['echecs'], 'bi-x-octagon', 'gold', route('admin.securite.index', ['type' => 'connexion_echouee'])],
        ['Blocages anti-intrusion (24 h)', $synthese['blocages'], 'bi-lock', 'violet', route('admin.securite.index', ['type' => 'connexion_bloquee'])],
        ['Accès refusés (24 h)', $synthese['refus'], 'bi-sign-stop', 'blue', route('admin.securite.index', ['type' => 'acces_refuse'])],
    ]])

    @if ($ipSuspectes->isNotEmpty())
        <section class="dash-card span-12" style="margin-bottom: 20px;">
            <div class="dash-card-header"><h2>Adresses les plus actives en échecs et refus (24 h)</h2></div>
            <div class="dash-card-body">
                <ul class="dash-list">
                    @foreach ($ipSuspectes as $ligne)
                        <li><span class="dash-initials" aria-hidden="true"><i class="bi bi-globe2"></i></span>
                            <span class="dash-list-main"><a href="{{ route('admin.securite.index', ['ip' => $ligne->ip]) }}">{{ $ligne->ip }}</a><small>Échecs de connexion, blocages ou accès refusés</small></span>
                            <span class="dash-pill {{ $ligne->total >= 10 ? 'is-late' : '' }}">{{ $ligne->total }}</span></li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    <section class="card">
        <form method="GET" class="btn-group" style="margin-bottom: 18px; align-items: flex-end; flex-wrap: wrap;">
            <div><label class="form-label" for="fPeriode">Période</label>
                <select id="fPeriode" name="periode" class="form-select" data-envoi-auto>
                    @foreach (['jour' => 'Aujourd’hui', '7' => '7 jours', '30' => '30 jours', '90' => '3 mois', 'tout' => 'Tout (1 an)'] as $cle => $libelle)
                        <option value="{{ $cle }}" @selected($filtres['periode'] === (string) $cle)>{{ $libelle }}</option>
                    @endforeach
                    @if (! $filtres['periode'])<option value="" selected>Du {{ $filtres['du']->format('d/m/Y') }} au {{ $filtres['au']->format('d/m/Y') }}</option>@endif
                </select></div>
            <div><label class="form-label" for="fNiveau">Niveau</label>
                <select id="fNiveau" name="niveau" class="form-select" data-envoi-auto><option value="">Tous</option>
                    @foreach (SecurityEvent::NIVEAUX as $cle => $libelle)<option value="{{ $cle }}" @selected(($filtres['niveau'] ?? '') === $cle)>{{ $libelle }}</option>@endforeach
                </select></div>
            <div><label class="form-label" for="fType">Événement</label>
                <select id="fType" name="type" class="form-select" data-envoi-auto><option value="">Tous</option>
                    @foreach (SecurityEvent::TYPES as $cle => $libelle)<option value="{{ $cle }}" @selected(($filtres['type'] ?? '') === $cle)>{{ $libelle }}</option>@endforeach
                </select></div>
            <div><label class="form-label" for="fQ">Compte ou identifiant</label>
                <input id="fQ" type="search" name="q" class="form-input" value="{{ $filtres['q'] }}" placeholder="e-mail, nom…"></div>
            @if ($filtres['ip'])<input type="hidden" name="ip" value="{{ $filtres['ip'] }}">@endif
            @if ($vue === 'chronologie')<input type="hidden" name="vue" value="chronologie">@endif
            <button type="submit" class="btn primary">Filtrer</button>
            @if ($filtres['niveau'] || $filtres['type'] || $filtres['ip'] || $filtres['q'] !== '' || $filtres['periode'] !== '30')<a class="btn" href="{{ route('admin.securite.index') }}">Réinitialiser</a>@endif
        </form>

        <div class="journal-presentation">
            @include('statistiques._vues', ['vue' => $vue, 'vues' => ['tableau' => 'Tableau', 'chronologie' => 'Chronologie'],
                'base' => route('admin.securite.index'), 'requete' => array_diff_key(request()->query(), ['vue' => 1, 'page' => 1])])
            <span class="journal-total">{{ $evenements->total() }} événement{{ $evenements->total() > 1 ? 's' : '' }} · page {{ $evenements->currentPage() }} sur {{ $evenements->lastPage() }}</span>
        </div>

        @if ($evenements->isEmpty())
            <x-empty-state icon="check" title="Aucun événement pour ces critères." />
        @elseif ($vue === 'chronologie')
            @foreach ($evenements->getCollection()->groupBy(fn ($e) => $e->created_at->toDateString()) as $date => $jour)
                <h2 class="journal-jour">{{ ucfirst(\Illuminate\Support\Carbon::parse($date)->locale('fr')->translatedFormat('l j F Y')) }} <span>{{ $jour->count() }}</span></h2>
                <ol class="journal-liste">
                    @foreach ($jour as $e)
                        <li class="journal-entree">
                            <time datetime="{{ $e->created_at->toIso8601String() }}">{{ $e->created_at->format('H:i') }}</time>
                            <span class="journal-icone securite-{{ $e->niveau }}" aria-hidden="true"><i class="bi {{ ['critique' => 'bi-shield-exclamation', 'avertissement' => 'bi-exclamation-triangle'][$e->niveau] ?? 'bi-info-circle' }}"></i></span>
                            <div class="journal-texte">
                                <p><strong>{{ $e->libelleType() }}</strong> {{ $e->description }}@if ($e->occurrences() > 1) <span class="journal-badge">{{ $e->occurrences() }} fois en une heure</span>@endif</p>
                                <p class="journal-meta">
                                    <span class="journal-profil">{{ SecurityEvent::NIVEAUX[$e->niveau] ?? $e->niveau }}</span>
                                    <span>{{ $e->user?->email ?? ($e->identifiant ?: 'Compte inconnu') }}</span>
                                    @if ($e->ip)<span>· <a class="table-link" href="{{ route('admin.securite.index', ['ip' => $e->ip, 'vue' => 'chronologie']) }}">{{ $e->ip }}</a></span>@endif
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endforeach
            {{ $evenements->links() }}
        @else
            <div class="table-responsive" tabindex="0" role="region" aria-label="Événements de sécurité">
                <table class="market-table">
                    <thead><tr><th scope="col">Date</th><th scope="col">Niveau</th><th scope="col">Événement</th><th scope="col">Compte</th><th scope="col">Adresse IP</th></tr></thead>
                    <tbody>
                        @foreach ($evenements as $e)
                            <tr>
                                <td>{{ $e->created_at->format('d/m/Y H:i:s') }}</td>
                                <td><span class="status-badge {{ ['critique' => 'status-loss', 'avertissement' => 'status-neutral'][$e->niveau] ?? 'status-muted' }}">{{ SecurityEvent::NIVEAUX[$e->niveau] ?? $e->niveau }}</span></td>
                                <td><strong>{{ $e->libelleType() }}</strong><small>{{ $e->description }}@if ($e->occurrences() > 1) · {{ $e->occurrences() }} fois en une heure @endif</small></td>
                                <td>{{ $e->user?->name ?? ($e->identifiant ?: '-') }}@if ($e->user)<small>{{ $e->user->email }}</small>@endif</td>
                                <td><a class="table-link" href="{{ route('admin.securite.index', ['ip' => $e->ip]) }}">{{ $e->ip ?? '-' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $evenements->links() }}
        @endif
    </section>
@endsection
