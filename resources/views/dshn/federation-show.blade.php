@extends('layouts.dashboard', ['active' => 'federations'])

@section('title', $federation->federation_name)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <style>
        .log-icon { width: 36px; height: 36px; border-radius: 50%; flex-shrink: 0; display: flex; align-items: center; justify-content: center; background: var(--bg-secondary, rgba(255,255,255,0.08)); }
        .log-icon svg { width: 16px; height: 16px; }
        .log-icon.created, .log-icon.validated { color: var(--color-success, #5CBE8D); }
        .log-icon.updated { color: var(--color-primary, #129850); }
        .log-icon.rejected, .log-icon.deleted { color: var(--color-danger, #E5484D); }
        .log-item { display: flex; gap: 14px; align-items: flex-start; padding: 14px 0; border-bottom: 1px solid var(--border, #333); }
        .log-item:last-child { border-bottom: none; }
        .log-desc { font-size: 14px; }
        .log-meta { font-size: 12px; color: var(--text-secondary); margin-top: 2px; }
        .fed-arrete { margin: 6px 0 2px; color: var(--text-primary); font-size: 15px; }
    </style>
@endpush

@section('content')
    @php
        $saveIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>';
        $logIcons = [
            'created' => '<path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            'validated' => '<polyline points="20 6 9 17 4 12"/>',
            'rejected' => '<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>',
            'updated' => '<path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>',
            'deleted' => '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/>',
        ];
    @endphp

    <div class="page-header">
        <nav class="breadcrumb" aria-label="Fil d'Ariane">
            <a href="{{ role_route('federations.index') }}">Fédérations</a>
            <span class="breadcrumb-separator">/</span>
            <span class="breadcrumb-current">{{ $federation->federation_name }}</span>
        </nav>
        <h1 style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            {{ $federation->federation_name }}
            <x-status-badge :status="$federation->status" />
        </h1>
        <p class="fed-arrete">
            <strong>Arrêté n° {{ $federation->arrete_numero ?: 'non renseigné' }}</strong>{{ $federation->arrete_date ? ' du '.$federation->arrete_date->format('d/m/Y') : '' }}
            @if ($federation->arrete_fichier)
                · <a class="table-link" href="{{ role_route('federations.arrete', $federation) }}" target="_blank" rel="noopener">Voir le PDF de l’arrêté</a>
            @else
                · <span class="arrete-absent">PDF de l’arrêté non joint</span>
            @endif
        </p>
        <p>{{ $federation->email }} · inscrite le {{ $federation->created_at->format('d/m/Y') }}</p>
        @if ($federation->status === 'rejected' && $federation->rejection_reason)
            <p style="color: var(--color-danger, #E5484D); margin-top: 8px;">Motif du rejet : {{ $federation->rejection_reason }}</p>
        @endif
        @if ($federation->status === 'rejected')
            <p class="strength-text">La fédération voit ce motif à sa connexion : elle peut corriger sa demande et la renvoyer.</p>
        @endif
    </div>

    <div class="market-stats" style="margin-bottom: 24px;">
        <div class="market-stat">
            <div class="market-stat-label">Documents déposés</div>
            <div class="market-stat-value">{{ $stats['total'] }}</div>
        </div>
        <div class="market-stat">
            <div class="market-stat-label">Validés</div>
            <div class="market-stat-value">{{ $stats['valide'] }}</div>
        </div>
        <div class="market-stat">
            <div class="market-stat-label">Soumis</div>
            <div class="market-stat-value">{{ $stats['soumis'] }}</div>
        </div>
        <div class="market-stat">
            <div class="market-stat-label">Rejetés</div>
            <div class="market-stat-value">{{ $stats['rejete'] }}</div>
        </div>
    </div>

    @if ($federation->status === 'pending')
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Validation du compte</h2>
            </div>
            <p class="strength-text">Vérifiez l’arrêté avant de valider : <strong>n° {{ $federation->arrete_numero ?: 'non renseigné' }}</strong>{{ $federation->arrete_date ? ' du '.$federation->arrete_date->format('d/m/Y') : '' }}.</p>
            @if ($federation->demande_corrigee_at)
                {{-- Demande renvoyée après un rejet : motif d'origine et ce que la fédération a changé. --}}
                <div class="notice notice-info demande-corrigee-detail">
                    <strong>Demande corrigée par la fédération le {{ $federation->demande_corrigee_at->format('d/m/Y à H:i') }}</strong>, après un rejet.
                    @if ($motif = $correction?->details['motif_du_rejet'] ?? $federation->rejection_reason)
                        <br>Motif du rejet : « {{ $motif }} »
                    @endif
                    @if (! empty($correction?->details['modifications']))
                        <ul>
                            @foreach ($correction->details['modifications'] as $champ => $valeurs)
                                <li>{{ $champ }} : {{ \App\Models\ActivityLog::valeurLisible($champ, $valeurs['avant'] ?? null) }} → <strong>{{ \App\Models\ActivityLog::valeurLisible($champ, $valeurs['apres'] ?? null) }}</strong></li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($correction && str_contains($correction->description, 'PDF de l'))
                        <br>{{ str_contains($correction->description, 'remplacé') ? 'Nouveau PDF de l’arrêté joint.' : 'PDF de l’arrêté joint.' }}
                    @elseif ($correction && empty($correction->details['modifications']))
                        <br>Aucune information modifiée : la fédération maintient sa demande.
                    @endif
                </div>
            @endif
            @unless ($federation->arrete_fichier)
                <p class="notice notice-warning">Demande faite avant que le PDF de l’arrêté soit demandé : obtenez-le auprès de la fédération, puis joignez-le dans « Modifier le compte » ci-dessous.</p>
            @endunless
            <div class="btn-group">
                @if ($federation->arrete_fichier)
                    <a class="btn" href="{{ role_route('federations.arrete', $federation) }}" target="_blank" rel="noopener"><x-ui-icon name="eye" /> Ouvrir le PDF de l’arrêté</a>
                @endif
                <form method="POST" action="{{ role_route('federations.validate', $federation) }}">
                    @csrf
                    <button type="submit" class="btn primary">Valider le compte</button>
                </form>
                <button type="button" class="btn danger js-reject-reason" data-action="{{ role_route('federations.reject', $federation) }}" data-aide="La fédération verra ce motif à sa connexion : elle pourra corriger sa demande et la renvoyer.">Rejeter</button>
            </div>
        </div>
    @endif

    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header">
            <h2 class="card-title">Documents déposés</h2>
        </div>
        @if ($reports->isEmpty())
            <x-empty-state icon="inbox" title="Aucun document déposé pour le moment." />
        @else
            <div class="table-responsive">
            <table class="market-table">
                <thead>
                    <tr>
                        <th>Année</th>
                        <th>Document</th>
                        <th>Déposé le</th>
                        <th>Statut</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td>{{ $report->year }}</td>
                            <td>{{ $report->typeLabel() }}</td>
                            <td>{{ $report->created_at->format('d/m/Y H:i') }}</td>
                            <td><x-status-badge :status="$report->status" /></td>
                            <td><a href="{{ route('activity-form.show', $report) }}" class="security-btn">Voir le détail</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>

    @include('evolution.carte', ['evolution' => $evolution])

    {{-- Justification des activités : dépôt ouvert jusqu'au délai du quitus ; après,
         la DSHN ou l'administration peut le rouvrir pour un programme. --}}
    <section class="card ouv-card" id="justification" aria-labelledby="justificationTitre">
        <div class="card-header">
            <h2 class="card-title" id="justificationTitre">Justification des activités</h2>
        </div>
        <p class="ouv-intro">La fédération justifie auprès de la DGF chaque activité de son programme réaménagé : elle déclare la fin réelle de l’activité et dispose du <strong>délai figé sur son quitus</strong> pour en transmettre les pièces. Passé ce délai, le dépôt est fermé : vous pouvez le rouvrir pour un programme, de préférence avec une date limite.</p>

        @forelse ($programmesQuitus as $programme)
            @php
                $total = $programme->lignes->count();
                $validees = $programme->nombreJustifiees();
                // Justifications bloquées : délai (fin réelle + N jours) passé sans transmission dans le délai.
                $horsDelai = $programme->lignes->filter(fn ($l) => $programme->delaiDepasse($l)
                    && ! $programme->transmiseDansLeDelai($l)
                    && ! in_array($l->justification?->status, ['soumis', 'valide'], true))->count();
                // Alerte : pas encore justifiées alors que leur fin prévue + délai est passée.
                $finPrevueDepassee = $programme->lignes->filter(fn ($l) => ! $l->justification && $programme->finPrevueDepassee($l))->count();
                $reouverture = $programme->reouverture;
            @endphp
            <div class="jus-programme">
                <ul class="ouv-list">
                    <li>
                        <div class="ouv-body">
                            <strong>Programme réaménagé {{ $programme->annee }}</strong>
                            <span>{{ $validees }} sur {{ $total }} {{ $total > 1 ? 'activités validées' : 'activité validée' }} par la DGF · quitus délivré le {{ $programme->allocation->quitus_delivered_at->format('d/m/Y') }} · délai : {{ \App\Support\Delais::libelle($programme->jours()) }}</span>
                            @if ($reouverture)
                                <span>Dépôt rouvert {{ $reouverture->expires_on ? 'jusqu’au '.$reouverture->expires_on->format('d/m/Y') : 'sans date limite' }} · accordé le {{ $reouverture->created_at->format('d/m/Y') }}{{ $reouverture->grantedBy ? ' par '.$reouverture->grantedBy->name : '' }}</span>
                                <span class="ouv-motif">Motif : {{ $reouverture->motif }}</span>
                            @elseif ($horsDelai)
                                <span class="jus-alerte">{{ $horsDelai }} {{ $horsDelai > 1 ? 'activités n’ont pas été transmises' : 'activité n’a pas été transmise' }} avant le délai.</span>
                            @endif
                            @if ($finPrevueDepassee)
                                <span>{{ $finPrevueDepassee }} {{ $finPrevueDepassee > 1 ? 'activités ne sont pas encore justifiées' : 'activité n’est pas encore justifiée' }} alors que la fin prévue au programme est dépassée.</span>
                            @endif
                        </div>
                        @if ($reouverture)
                            <span class="status-badge status-gain">Rouvert</span>
                            <form method="POST" action="{{ role_route('ouvertures.destroy', $reouverture) }}" data-confirm="Refermer le dépôt des justifications {{ $programme->annee }} pour {{ $federation->federation_name }} ? Les activités dont le délai est dépassé ne pourront plus être justifiées." data-confirm-tone="danger" data-confirm-label="Refermer">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm danger">Refermer</button>
                            </form>
                        @elseif ($horsDelai)
                            <span class="status-badge status-loss">Dépôt fermé</span>
                        @else
                            <span class="status-badge status-muted">Dans les délais</span>
                        @endif
                    </li>
                </ul>
                @if (! $reouverture && $horsDelai)
                    <form method="POST" action="{{ role_route('ouvertures.store', $federation) }}" class="ouv-form is-court">
                        @csrf
                        <input type="hidden" name="type" value="activites">
                        <input type="hidden" name="year" value="{{ $programme->annee }}">
                        <p class="ouv-form-title">Rouvrir le dépôt du programme {{ $programme->annee }}</p>
                        <div class="form-group">
                            <label class="form-label" for="jusMotif{{ $programme->annee }}">Motif</label>
                            <input id="jusMotif{{ $programme->annee }}" type="text" name="motif" class="form-input" maxlength="255" placeholder="Ex. Pièces reçues tardivement du partenaire" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="jusLimite{{ $programme->annee }}">Jusqu’au <span class="optional">(facultatif)</span></label>
                            <input id="jusLimite{{ $programme->annee }}" type="date" name="expires_on" class="form-input" min="{{ today()->format('Y-m-d') }}">
                        </div>
                        <div class="ouv-form-actions">
                            <button type="submit" class="btn primary"><x-ui-icon name="lock" /> Rouvrir le dépôt</button>
                        </div>
                    </form>
                @endif
            </div>
        @empty
            <p class="ouv-empty">Aucun programme réaménagé avec quitus délivré pour cette fédération : rien à justifier pour l’instant.</p>
        @endforelse
    </section>

    @if (auth()->user()->isAdmin())
        @php
            // La justification des activités se rouvre dans la carte ci-dessus.
            $saisies = \Illuminate\Support\Arr::except(\App\Support\PeriodeSaisie::LIBELLES, \App\Support\PeriodeSaisie::ACTIVITES);
            $droit = fn ($type) => \App\Support\PeriodeSaisie::anneeDeDroit($type);
        @endphp
        {{-- Programmes hors exercice : seule l'administration peut rouvrir une autre année. --}}
        <section class="card ouv-card" id="ouvertures" aria-labelledby="ouverturesTitre">
            <div class="card-header">
                <h2 class="card-title" id="ouverturesTitre">Saisie hors session</h2>
            </div>
            <p class="ouv-intro">Les programmes budgétisé et réaménagé ne se saisissent que pendant leurs sessions de dépôt (<a href="{{ role_route('delais.index') }}">Délais et sessions</a>). Vous pouvez rouvrir exceptionnellement une année pour une fédération, pour un programme précis.</p>

            @if ($ouvertures->isEmpty())
                <p class="ouv-empty">Aucune ouverture exceptionnelle de programme pour cette fédération.</p>
            @else
                <ul class="ouv-list">
                    @foreach ($ouvertures as $ouverture)
                        @php $expiree = $ouverture->expires_on && $ouverture->expires_on->lt(today()); @endphp
                        <li @class(['is-expired' => $expiree])>
                            <div class="ouv-body">
                                <strong>{{ $saisies[$ouverture->type] ?? $ouverture->type }} {{ $ouverture->year }}</strong>
                                <span>{{ $ouverture->expires_on ? ($expiree ? 'Expirée le ' : 'Jusqu’au ').$ouverture->expires_on->format('d/m/Y') : 'Sans date limite' }} · accordée le {{ $ouverture->created_at->format('d/m/Y') }}{{ $ouverture->grantedBy ? ' par '.$ouverture->grantedBy->name : '' }}</span>
                                <span class="ouv-motif">Motif : {{ $ouverture->motif }}</span>
                            </div>
                            <span class="status-badge {{ $expiree ? 'status-muted' : 'status-gain' }}">{{ $expiree ? 'Expirée' : 'Active' }}</span>
                            <form method="POST" action="{{ route('admin.ouvertures.destroy', $ouverture) }}" data-confirm="Refermer la saisie « {{ $saisies[$ouverture->type] ?? $ouverture->type }} » {{ $ouverture->year }} pour {{ $federation->federation_name }} ? La fédération ne pourra plus rien y saisir." data-confirm-tone="danger" data-confirm-label="Refermer">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm danger">Refermer</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('admin.ouvertures.store', $federation) }}" class="ouv-form">
                @csrf
                <p class="ouv-form-title">Ouvrir une année</p>
                <div class="form-group">
                    <label class="form-label" for="ouvType">Saisie</label>
                    <select id="ouvType" name="type" class="form-select" required>
                        @foreach ($saisies as $cle => $libelle)
                            <option value="{{ $cle }}" @selected(old('type') === $cle)>{{ $libelle }} (hors session)</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="ouvAnnee">Année à rouvrir</label>
                    <input id="ouvAnnee" type="number" name="year" class="form-input" min="2000" max="2100" value="{{ old('year', $droit('programme_budgetise') - 1) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="ouvLimite">Date limite <span class="optional">(facultatif)</span></label>
                    <input id="ouvLimite" type="date" name="expires_on" class="form-input" min="{{ today()->format('Y-m-d') }}" value="{{ old('expires_on') }}">
                </div>
                <div class="form-group ouv-motif-field">
                    <label class="form-label" for="ouvMotif">Motif</label>
                    <input id="ouvMotif" type="text" name="motif" class="form-input" maxlength="255" placeholder="Ex. Programme 2026 déposé hors délai" value="{{ old('motif') }}" required>
                </div>
                <div class="ouv-form-actions">
                    <button type="submit" class="btn primary"><x-ui-icon name="lock" /> Ouvrir la saisie</button>
                </div>
            </form>
        </section>
    @endif

    {{-- Gestion du compte : agents DSHN et administration (mêmes actions sous /dshn et /admin). --}}
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Modifier le compte</h2>
            </div>
            <form method="POST" action="{{ role_route('federations.update', $federation) }}" class="form-grid" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="form-group">
                    <label class="form-label">Nom de la fédération</label>
                    <input type="text" name="federation_name" class="form-input" value="{{ $federation->federation_name }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="fedArreteNumero">N° de l’arrêté</label>
                    <input type="text" id="fedArreteNumero" name="arrete_numero" class="form-input" value="{{ old('arrete_numero', $federation->arrete_numero) }}" maxlength="255" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="fedArreteDate">Date de l’arrêté</label>
                    <input type="date" id="fedArreteDate" name="arrete_date" class="form-input" value="{{ old('arrete_date', optional($federation->arrete_date)->format('Y-m-d')) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="fedArreteFichier">{{ $federation->arrete_fichier ? 'Remplacer le PDF de l’arrêté' : 'Joindre le PDF de l’arrêté' }} (facultatif)</label>
                    <input type="file" id="fedArreteFichier" name="arrete_fichier" class="form-input" accept=".pdf,application/pdf" aria-describedby="fedArreteFichierAide">
                    <small id="fedArreteFichierAide" class="form-hint">PDF, 5 Mo maximum.</small>
                </div>
                <div class="form-group">
                    <label class="form-label">E-mail</label>
                    <input type="email" name="email" class="form-input" value="{{ $federation->email }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Statut</label>
                    <select name="status" class="form-select">
                        <option value="pending" {{ $federation->status === 'pending' ? 'selected' : '' }}>En attente</option>
                        <option value="active" {{ $federation->status === 'active' ? 'selected' : '' }}>Actif</option>
                        <option value="rejected" {{ $federation->status === 'rejected' ? 'selected' : '' }}>Rejeté</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Nouveau mot de passe (facultatif)</label>
                    <input type="password" name="password" class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">Confirmer le mot de passe</label>
                    <input type="password" name="password_confirmation" class="form-input">
                </div>
                <div class="form-group full-width">
                    <button type="submit" class="btn primary">Enregistrer les modifications</button>
                </div>
            </form>
        </div>

        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Zone de danger</h2>
            </div>
            <form method="POST" action="{{ role_route('federations.destroy', $federation) }}" data-confirm="Supprimer le compte de {{ $federation->federation_name }} ?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn danger">Supprimer ce compte</button>
            </form>
        </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Historique</h2>
            @unless (auth()->user()->isAdminMetier())
                <a class="btn" href="{{ role_route('activity-log.index', ['federation' => $federation->id, 'periode' => 'tout']) }}">Tout l’historique dans le journal</a>
            @endunless
        </div>
        @if ($logs->isEmpty())
            <x-empty-state icon="clock" title="Aucune action enregistrée pour cette fédération." />
        @else
            @foreach ($logs as $log)
                <div class="log-item">
                    <div class="log-icon {{ $log->action }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">{!! $logIcons[$log->action] ?? $logIcons['updated'] !!}</svg>
                    </div>
                    <div>
                        <div class="log-desc">
                            @if ($log->causer_name)
                                <strong>{{ $log->causer_name }}</strong> {{ $log->description }}
                            @else
                                {{ $log->description }}
                            @endif
                        </div>
                        <div class="log-meta">{{ $log->created_at->format('d/m/Y à H:i') }}@if ($log->typeLibelle()) · {{ $log->typeLibelle() }}@endif</div>
                    </div>
                </div>
            @endforeach
        @endif
    </div>
@endsection
