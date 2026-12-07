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
        'downloaded' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><path d="M12 15V3"/>',
        'exported' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 15l2 2 4-4"/>',
    ];
    // Adresses IP : super administrateur seulement (la DSHN voit le journal sans elles).
    $voirIp = auth()->user()->isSuperAdmin();
    $base = array_filter(['profil' => $filtres['profil'], 'type' => $filtres['type'], 'federation' => $filtres['federation'], 'q' => $filtres['q'] ?: null, 'vue' => $vue === 'tableau' ? 'tableau' : null]);
    $jour = function (string $date) {
        $d = \Illuminate\Support\Carbon::parse($date);

        return match (true) {
            $d->isToday() => 'Aujourd’hui',
            $d->isYesterday() => 'Hier',
            default => ucfirst($d->locale('fr')->translatedFormat('l j F Y')),
        };
    };
    $periodes = ['jour' => 'Aujourd’hui', '7' => '7 jours', '30' => '30 jours', '90' => '3 mois', 'tout' => 'Tout'];
    $filtresActifs = $filtres['profil'] || $filtres['action'] || $filtres['type'] || $filtres['federation'] || $filtres['q'] !== '';
    $total = $compteurs->sum();
@endphp

@section('content')
    <x-page-heading title="Journal d’activité" eyebrow="Traçabilité"
        description="Toutes les actions enregistrées sur la plateforme : qui a fait quoi, quand, et sur quel dossier.">
        <a class="btn" href="{{ role_route('activity-log.rapport', ['du' => $filtres['du']->format('Y-m-d'), 'au' => $filtres['au']->format('Y-m-d')]) }}" title="Synthèse de la période en PDF, à remettre à un contrôleur"><x-ui-icon name="file" /> Rapport d’audit (PDF)</a>
            <a class="btn" href="{{ role_route('activity-log.export', request()->query()) }}"><x-ui-icon name="download" /> Exporter (Excel)</a>
    </x-page-heading>

    <form method="GET" action="{{ role_route('activity-log.index') }}" class="card journal-filtres" role="search">
        <div class="journal-periodes" role="group" aria-label="Période">
            @foreach ($periodes as $cle => $libelle)
                <a href="{{ role_route('activity-log.index', array_filter(['periode' => (string) $cle, 'action' => $filtres['action']] + $base)) }}" @class(['journal-periode', 'is-active' => $filtres['periode'] === (string) $cle])>{{ $libelle }}</a>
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
            <div class="form-group">
                <label class="form-label" for="jType">Élément concerné</label>
                <select id="jType" name="type" class="form-select">
                    <option value="">Tous</option>
                    @foreach ($types as $cle => $libelle)<option value="{{ $cle }}" @selected($filtres['type'] === $cle)>{{ $libelle }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="jFederation">Fédération</label>
                <select id="jFederation" name="federation" class="form-select">
                    <option value="">Toutes</option>
                    @foreach ($federations as $id => $nom)<option value="{{ $id }}" @selected($filtres['federation'] === $id)>{{ $nom }}</option>@endforeach
                </select>
            </div>
            <div class="form-group journal-recherche"><label class="form-label" for="jQ">Recherche</label><input id="jQ" type="search" name="q" class="form-input" value="{{ $filtres['q'] }}" placeholder="Fédération, agent, mot de la description…"></div>
            @if ($vue === 'tableau')<input type="hidden" name="vue" value="tableau">@endif
            <div class="journal-boutons">
                <button type="submit" class="btn primary">Filtrer</button>
                @if ($filtresActifs || (string) $filtres['periode'] !== '30')<a href="{{ role_route('activity-log.index') }}" class="btn">Réinitialiser</a>@endif
            </div>
        </div>
    </form>

    <div class="journal-compteurs" aria-label="Actions de la période">
        <div class="is-total"><strong>{{ $total }}</strong><span>action{{ $total > 1 ? 's' : '' }} du {{ $filtres['du']->format('d/m/Y') }} au {{ $filtres['au']->format('d/m/Y') }}</span></div>
        @foreach ($actions as $cle => $libelle)
            <a href="{{ role_route('activity-log.index', array_filter(['du' => $filtres['du']->format('Y-m-d'), 'au' => $filtres['au']->format('Y-m-d'), 'action' => $filtres['action'] === $cle ? null : $cle] + $base)) }}" @class(['journal-compteur', 'is-'.$cle, 'is-active' => $filtres['action'] === $cle])>
                <strong>{{ (int) $compteurs->get($cle, 0) }}</strong><span>{{ $libelle }}</span>
            </a>
        @endforeach
    </div>

    <div class="journal-presentation">
        @include('statistiques._vues', ['vue' => $vue, 'vues' => ['chronologie' => 'Chronologie', 'tableau' => 'Tableau'],
            'base' => role_route('activity-log.index'), 'requete' => array_diff_key(request()->query(), ['vue' => 1, 'page' => 1])])
        <span class="journal-total">{{ $logs->total() }} action{{ $logs->total() > 1 ? 's' : '' }} · page {{ $logs->currentPage() }} sur {{ $logs->lastPage() }}</span>
    </div>

    <section class="card journal" aria-label="Actions">
        @if ($logs->isNotEmpty() && $vue === 'tableau')
            <div class="table-responsive" tabindex="0" role="region" aria-label="Actions enregistrées">
                <table class="market-table journal-tableau" data-pagination="non">
                    <thead><tr><th scope="col">Date</th><th scope="col">Acteur</th><th scope="col">Action</th><th scope="col">Description</th><th scope="col">Élément</th><th scope="col">Fédération</th>@if ($voirIp)<th scope="col">Adresse IP</th>@endif</tr></thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td class="journal-tableau-date">{{ $log->created_at->format('d/m/Y') }}<small>{{ $log->created_at->format('H:i') }}</small></td>
                                <td><strong>{{ $log->causer_name ?? 'Système' }}</strong>@if ($log->causer)<small>{{ \App\Support\PlatformNavigation::roleLabel($log->causer) }}</small>@endif</td>
                                <td><span class="journal-badge is-{{ $log->action }}">{{ $actions[$log->action] ?? $log->action }}</span></td>
                                <td>{{ $log->description }}
                                    @if (! empty($log->details['modifications']))<small>@foreach ($log->details['modifications'] as $champ => $v){{ $champ }} : {{ \App\Models\ActivityLog::valeurLisible($champ, $v['avant'] ?? null) }} → {{ \App\Models\ActivityLog::valeurLisible($champ, $v['apres'] ?? null) }}@if (! $loop->last) ; @endif @endforeach</small>@endif
                                </td>
                                <td>{{ $log->typeLibelle() ?? '-' }}</td>
                                <td>{{ $log->federation?->federation_name ?? $log->subject_name ?? '-' }}</td>
                                @if ($voirIp)<td class="journal-ip">{{ $log->ip ?? '-' }}</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($logs->hasPages())<div class="platform-pagination">{{ $logs->links() }}</div>@endif
        @elseif ($logs->isEmpty())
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
                                    @if ($log->typeLibelle())<span>· {{ $log->typeLibelle() }}</span>@endif
                                    @if ($log->federation?->federation_name ?? $log->subject_name)<span>· {{ $log->federation?->federation_name ?? $log->subject_name }}</span>@endif
                                    @if ($voirIp && $log->ip)<span class="journal-ip" title="Adresse IP de l’auteur">· {{ $log->ip }}</span>@endif
                                </p>
                                @if (! empty($log->details['modifications']))
                                    <ul class="journal-modifs" aria-label="Valeurs modifiées">
                                        @foreach ($log->details['modifications'] as $champ => $v)
                                            <li><span>{{ $champ }}</span> <del>{{ \App\Models\ActivityLog::valeurLisible($champ, $v['avant'] ?? null) }}</del> <span aria-hidden="true">→</span><span class="sr-only">devient</span> <ins>{{ \App\Models\ActivityLog::valeurLisible($champ, $v['apres'] ?? null) }}</ins></li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if (! empty($log->details['pieces']))
                                    <p class="journal-meta">Fichiers : {{ implode(', ', $log->details['pieces']) }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endforeach
            @if ($logs->hasPages())<div class="platform-pagination">{{ $logs->links() }}</div>@endif
        @endif
    </section>

    @if (auth()->user()->isSuperAdmin())
        <section class="card journal-conservation" aria-labelledby="conservationTitre">
            <h2 id="conservationTitre" class="card-title">Conservation et archives</h2>
            <p class="form-hint">Le journal reste consultable ici pendant la durée choisie. Au-delà, il est mis aux archives
                sur le serveur (une archive par année), puis retiré de cet écran. Rien n’est perdu : l’équipe technique peut le retrouver.</p>
            <form method="POST" action="{{ route('admin.activity-log.conservation') }}" class="btn-group" style="align-items: flex-end;">
                @csrf
                @method('PUT')
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="conservationAnnees">Durée de conservation (années)</label>
                    <input id="conservationAnnees" type="number" name="annees" min="{{ \App\Support\ConservationJournal::MIN_ANNEES }}" max="{{ \App\Support\ConservationJournal::MAX_ANNEES }}"
                        class="form-input" style="max-width: 140px;" required value="{{ old('annees', $conservation['annees']) }}">
                    @error('annees')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="btn primary">Enregistrer</button>
            </form>
            @if ($conservation['archives'])
                <p class="form-hint" style="margin-top: 12px;">Archives produites :
                    @foreach ($conservation['archives'] as $archive){{ preg_match('/(\d{4})/', $archive['fichier'], $an) ? 'année '.$an[1] : 'archive' }} ({{ number_format($archive['taille'] / 1024, 0, ',', ' ') }} Ko)@if (! $loop->last), @endif @endforeach</p>
            @endif
        </section>
    @endif
@endsection
