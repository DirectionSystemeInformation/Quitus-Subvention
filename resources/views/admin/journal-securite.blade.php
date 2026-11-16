@extends('layouts.dashboard', ['active' => 'securite'])
@section('title', 'Journal de sécurité')
@use('App\Models\SecurityEvent')
@section('content')
    <x-page-heading title="Journal de sécurité" eyebrow="Administration"
        description="Connexions, échecs, blocages, accès refusés et changements de droits sur les deux portails. Les événements sont conservés un an." />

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
        <form method="GET" class="btn-group" style="margin-bottom: 18px; align-items: flex-end;">
            <div><label class="form-label" for="fNiveau">Niveau</label>
                <select id="fNiveau" name="niveau" class="form-select" data-envoi-auto><option value="">Tous</option>
                    @foreach (SecurityEvent::NIVEAUX as $cle => $libelle)<option value="{{ $cle }}" @selected(($filtres['niveau'] ?? '') === $cle)>{{ $libelle }}</option>@endforeach
                </select></div>
            <div><label class="form-label" for="fType">Événement</label>
                <select id="fType" name="type" class="form-select" data-envoi-auto><option value="">Tous</option>
                    @foreach (SecurityEvent::TYPES as $cle => $libelle)<option value="{{ $cle }}" @selected(($filtres['type'] ?? '') === $cle)>{{ $libelle }}</option>@endforeach
                </select></div>
            @if ($filtres)<a class="btn" href="{{ route('admin.securite.index') }}">Réinitialiser</a>@endif
        </form>

        @if ($evenements->isEmpty())
            <x-empty-state icon="check" title="Aucun événement pour ces critères." />
        @else
            <div class="table-responsive" tabindex="0" role="region" aria-label="Événements de sécurité">
                <table class="market-table">
                    <thead><tr><th scope="col">Date</th><th scope="col">Niveau</th><th scope="col">Événement</th><th scope="col">Compte</th><th scope="col">Adresse IP</th></tr></thead>
                    <tbody>
                        @foreach ($evenements as $e)
                            <tr>
                                <td>{{ $e->created_at->format('d/m/Y H:i:s') }}</td>
                                <td><span class="status-badge {{ ['critique' => 'status-loss', 'avertissement' => 'status-neutral'][$e->niveau] ?? 'status-muted' }}">{{ SecurityEvent::NIVEAUX[$e->niveau] ?? $e->niveau }}</span></td>
                                <td><strong>{{ $e->libelleType() }}</strong><small>{{ $e->description }}</small></td>
                                <td>{{ $e->user?->name ?? ($e->identifiant ?: '-') }}@if ($e->user)<small>{{ $e->user->email }}</small>@endif</td>
                                <td><a class="table-link" href="{{ route('admin.securite.index', ['ip' => $e->ip]) }}">{{ $e->ip ?? '-' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="margin-top: 16px;">{{ $evenements->links() }}</div>
        @endif
    </section>
@endsection
