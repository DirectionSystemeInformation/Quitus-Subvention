@extends('layouts.dashboard', ['active' => 'delais'])

@section('title', 'Délais et sessions')

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
@endpush

@section('content')
    <div class="delais-page">
        <x-page-heading title="Délais et sessions" eyebrow="Référentiels"
            description="Fixez le délai de dépôt des pièces justificatives, les sessions de dépôt des programmes budgétisés et réaménagés, et les seuils du suivi des fédérations." />

        <section class="card delais-card" aria-labelledby="delaiJustifTitre">
            <div class="card-header">
                <h2 class="card-title" id="delaiJustifTitre">Délai de dépôt des pièces justificatives</h2>
            </div>
            <p class="delais-intro">Quand une fédération justifie une activité, elle déclare sa <strong>date de fin réelle</strong>. Elle dispose ensuite de ce délai pour transmettre ses pièces à la DGF ; passé ce délai, seule la DSHN peut rouvrir le dépôt. Le délai est <strong>figé sur chaque quitus</strong> à sa délivrance : le modifier ici ne change pas les quitus déjà délivrés.</p>
            <form method="POST" action="{{ role_route('delais.justification.update') }}" class="delais-form">
                @csrf
                @method('PUT')
                <div class="form-group">
                    <label class="form-label" for="delaiJours">Délai</label>
                    <div class="delais-jours">
                        <input id="delaiJours" type="number" name="jours" class="form-input" min="1" max="365" step="1" inputmode="numeric" value="{{ old('jours', $jours) }}" required>
                        <span>jours après la fin de l’activité</span>
                    </div>
                </div>
                <button type="submit" class="btn primary">Enregistrer le délai</button>
            </form>
        </section>

        <section class="card delais-card" aria-labelledby="sessionsTitre">
            <div class="card-header">
                <h2 class="card-title" id="sessionsTitre">Sessions de dépôt des programmes</h2>
            </div>
            <p class="delais-intro">Pour chaque programme (budgétisé, puis réaménagé après la session d’arbitrage) et chaque année, fixez la période pendant laquelle les fédérations le saisissent et le transmettent. <strong>Le programme ne peut se remplir que pendant une session ouverte</strong> : avant l’ouverture, après la clôture ou sans session, la saisie est fermée (sauf ouverture exceptionnelle de l’administration).</p>

            @if ($sessions->isEmpty())
                <p class="ouv-empty">Aucune session fixée : les fédérations ne peuvent pas encore saisir leurs programmes.</p>
            @else
                <div class="table-responsive">
                    <table class="market-table delais-sessions">
                        <thead>
                            <tr>
                                <th scope="col">Programme</th>
                                <th scope="col">Ouverture</th>
                                <th scope="col">Clôture</th>
                                <th scope="col">État</th>
                                <th scope="col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sessions as $session)
                                @php [$etat, $ton] = match (true) { $session->estOuverte() => ['Ouverte', 'status-gain'], $session->estAVenir() => ['À venir', 'status-neutral'], default => ['Close', 'status-muted'] }; @endphp
                                <tr>
                                    <td><strong>{{ $types[$session->type] ?? $session->type }} {{ $session->annee }}</strong></td>
                                    <td>{{ $session->ouvre_le->format('d/m/Y') }}</td>
                                    <td>{{ $session->ferme_le->format('d/m/Y') }}</td>
                                    <td><span class="status-badge {{ $ton }}">{{ $etat }}</span></td>
                                    <td class="delais-actions">
                                        <button type="button" class="btn btn-sm" data-session-edit data-type="{{ $session->type }}" data-annee="{{ $session->annee }}" data-ouvre="{{ $session->ouvre_le->format('Y-m-d') }}" data-ferme="{{ $session->ferme_le->format('Y-m-d') }}">Modifier</button>
                                        <form method="POST" action="{{ role_route('delais.sessions.destroy', $session) }}" data-confirm="Supprimer la session du {{ mb_strtolower($types[$session->type] ?? 'programme') }} {{ $session->annee }} ? La saisie de ce programme sera fermée." data-confirm-tone="danger" data-confirm-label="Supprimer">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm danger">Supprimer</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <form method="POST" action="{{ role_route('delais.sessions.store') }}" class="ouv-form delais-session-form" id="sessionForm">
                @csrf
                <p class="ouv-form-title">Fixer une session</p>
                <div class="form-group">
                    <label class="form-label" for="sessionType">Programme</label>
                    <select id="sessionType" name="type" class="form-select" required>
                        @foreach ($types as $cle => $libelle)<option value="{{ $cle }}" @selected(old('type', 'programme_budgetise') === $cle)>{{ $libelle }}</option>@endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="sessionAnnee">Année</label>
                    <input id="sessionAnnee" type="number" name="annee" class="form-input" min="2000" max="2100" value="{{ old('annee', $anneeSuggeree) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="sessionOuvre">Ouverture</label>
                    <input id="sessionOuvre" type="date" name="ouvre_le" class="form-input" value="{{ old('ouvre_le') }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="sessionFerme">Clôture</label>
                    <input id="sessionFerme" type="date" name="ferme_le" class="form-input" value="{{ old('ferme_le') }}" required>
                </div>
                <div class="ouv-form-actions">
                    <button type="submit" class="btn primary">Enregistrer la session</button>
                </div>
            </form>
        </section>

        <section class="card delais-card" aria-labelledby="suiviSeuilsTitre">
            <div class="card-header">
                <h2 class="card-title" id="suiviSeuilsTitre">Seuils du suivi des fédérations</h2>
            </div>
            <p class="delais-intro">Le tableau de bord signale les <strong>fédérations à suivre</strong>. Une fédération y figure en priorité élevée pour un retard ou un manquement constaté (justification en retard, subvention peu justifiée, document renvoyé plusieurs fois), et à surveiller pour une tendance ou une échéance proche.</p>
            <form method="POST" action="{{ role_route('delais.suivi.update') }}" class="delais-seuils">
                @csrf
                @method('PUT')
                @foreach (\App\Support\FederationsASuivre::SEUILS as $cle => $seuil)
                    <div class="form-group">
                        <label class="form-label" for="seuil-{{ $cle }}">{{ $seuil['libelle'] }}</label>
                        <div class="delais-jours">
                            <input id="seuil-{{ $cle }}" type="number" name="seuils[{{ $cle }}]" class="form-input" min="{{ $seuil['min'] }}" max="{{ $seuil['max'] }}" step="1" inputmode="numeric"
                                value="{{ old('seuils.'.$cle, $seuils[$cle]) }}" aria-describedby="aide-{{ $cle }}" required>
                            <span>{{ $seuil['unite'] }}</span>
                        </div>
                        <p class="delais-aide" id="aide-{{ $cle }}">{{ $seuil['aide'] }}</p>
                    </div>
                @endforeach
                <div class="delais-seuils-actions">
                    <button type="submit" class="btn primary">Enregistrer les seuils</button>
                </div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script @nonce>
        // « Modifier » reprend la session dans le formulaire (une session par année).
        document.querySelectorAll('[data-session-edit]').forEach(bouton => {
            bouton.addEventListener('click', () => {
                document.getElementById('sessionType').value = bouton.dataset.type;
                document.getElementById('sessionAnnee').value = bouton.dataset.annee;
                document.getElementById('sessionOuvre').value = bouton.dataset.ouvre;
                document.getElementById('sessionFerme').value = bouton.dataset.ferme;
                document.getElementById('sessionForm').scrollIntoView({ block: 'center' });
                document.getElementById('sessionOuvre').focus();
            });
        });
    </script>
@endpush
