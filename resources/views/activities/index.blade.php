@extends('layouts.dashboard', ['active' => 'activities'])

@section('title', 'Activités réalisées')

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/activity-list.css') }}">
@endpush

@php
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    // Période courte : « 12–26 sept. 2026 », « 28 août – 3 sept. 2026 ».
    $periode = function ($activity) {
        $debut = $activity->date_debut;
        $fin = $activity->date_fin;
        if (! $debut && ! $fin) {
            return null;
        }
        $court = fn ($date, $format) => $date->locale('fr')->translatedFormat($format);
        if (! $debut || ! $fin || $debut->isSameDay($fin)) {
            return $court($debut ?? $fin, 'j M Y');
        }
        if ($debut->isSameMonth($fin)) {
            return $debut->format('j').'–'.$court($fin, 'j M Y');
        }

        return $debut->isSameYear($fin) ? $court($debut, 'j M').' – '.$court($fin, 'j M Y') : $court($debut, 'j M Y').' – '.$court($fin, 'j M Y');
    };
    $urlFiltre = fn ($statut) => route('activities.index', array_filter([
        'statut' => $statut === 'tous' ? null : $statut,
        'annee' => $year ?: null,
        'q' => $search !== '' ? $search : null,
    ]));
    $onglets = [
        'tous' => ['Toutes', $counts['total']],
        'a_faire' => ['À faire', $counts['a_faire']],
        'en_examen' => ['En examen DGF', $counts['en_examen']],
        'valide' => ['Validées', $counts['valide']],
    ];
@endphp

@section('content')
    <div class="al-page">
        <x-page-heading title="Activités réalisées" description="Justifiez auprès de la DGF chaque activité de votre programme réaménagé, avec ses pièces. Une fois validée, elle est versée automatiquement à votre rapport d’activité." />

        {{-- Programme réaménagé à justifier : une ligne par activité prévue (quitus délivré).
             Dépôt ouvert jusqu'au délai du quitus ; après, seule la DSHN peut le rouvrir. --}}
        @forelse ($programmes as $programme)
            @php
                $total = $programme->lignes->count();
                $validees = $programme->nombreJustifiees();
                $etats = $programme->lignes->mapWithKeys(fn ($l) => [$l->id => $programme->etat($l)]);
                $enRetard = $programme->lignes->filter(fn ($l) => $etats[$l->id]['retard'] && $l->justification?->status !== 'valide')->count();
                $fermees = $etats->where('code', 'ferme')->count();
                $rouvertes = $etats->where('rouvert', true)->count();
                $reouverture = $programme->reouverture;
            @endphp
            <section class="al-card al-programme" aria-labelledby="programme{{ $programme->annee }}">
                <header class="al-programme-head">
                    <div>
                        <h2 id="programme{{ $programme->annee }}">Programme réaménagé {{ $programme->annee }} à justifier</h2>
                        <p>{{ $validees }} sur {{ $total }} {{ $total > 1 ? 'activités validées' : 'activité validée' }} par la DGF @if ($enRetard)<strong class="al-age is-danger">· {{ $enRetard }} en retard</strong>@endif · pièces à déposer {{ \App\Support\Delais::libelle($programme->jours()) }}</p>
                    </div>
                    <div class="al-progress" role="img" aria-label="{{ $validees }} sur {{ $total }} activités validées"><span style="width: {{ $total ? round($validees / $total * 100) : 0 }}%"></span></div>
                </header>
                @if ($fermees)
                    <p class="al-delai-note is-ferme">
                        <x-ui-icon name="lock" />
                        <span><strong>{{ $fermees }} {{ $fermees > 1 ? 'activités ne peuvent plus être justifiées' : 'activité ne peut plus être justifiée' }}</strong> : le délai de dépôt des pièces est dépassé. Seule la DSHN peut rouvrir le dépôt ; contactez-la si nécessaire.</span>
                    </p>
                @elseif ($reouverture && $rouvertes)
                    <p class="al-delai-note is-rouvert">
                        <x-ui-icon name="clock" />
                        <span><strong>Dépôt rouvert par la DSHN{{ $reouverture->expires_on ? ' jusqu’au '.$reouverture->expires_on->format('d/m/Y') : '' }}</strong> pour les activités dont le délai est dépassé. Motif : {{ $reouverture->motif }}</span>
                    </p>
                @endif
                <div class="al-table-wrap">
                    <table class="al-table">
                        <thead>
                            <tr>
                                <th scope="col">Activité prévue</th>
                                <th scope="col" class="is-amount">Montant prévu</th>
                                <th scope="col">Période prévue</th>
                                <th scope="col">Dépôt des pièces</th>
                                <th scope="col">État</th>
                                <th scope="col"><span class="sr-only">Action</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($programme->lignes as $ligne)
                                @php
                                    $etat = $etats[$ligne->id];
                                    $j = $ligne->justification;
                                    [$action, $url, $primaire] = match (true) {
                                        $etat['code'] === 'ferme' => $j ? ['Consulter', route('activities.show', $j), false] : [null, null, false],
                                        ! $j => ['Justifier', route('activities.create', ['ligne' => $ligne->id]), true],
                                        $j->status === 'rejete' => ['Corriger', route('activities.edit', $j), true],
                                        $j->status === 'brouillon' => ['Continuer', route('activities.show', $j), true],
                                        $j->status === 'soumis' && ! $j->documents_count => ['Ajouter une pièce', route('activities.show', $j).'#adPieces', true],
                                        default => ['Consulter', route('activities.show', $j), false],
                                    };
                                @endphp
                                <tr>
                                    <td class="al-activity">
                                        <span class="al-name cap-first">{{ $ligne->designation ?: $ligne->sous_axe_label }}</span>
                                        <span class="al-axe"><span class="al-chip">{{ $ligne->sous_axe_code }}</span><span>{{ $ligne->sous_axe_label }}</span></span>
                                    </td>
                                    <td class="is-amount">{!! $ligne->montant !== null ? e($fcfa($ligne->montant)) : '<span class="al-muted">-</span>' !!}</td>
                                    <td class="al-period">{{ $ligne->periode() ?? '-' }}</td>
                                    <td class="al-period">
                                        {{ $etat['delai'] ? 'avant le '.$etat['delai']->format('d/m/Y') : $programme->jours().' j après la fin' }}
                                        @if ($etat['rouvert'] && ! in_array($j?->status, ['soumis', 'valide'], true))<span class="al-age is-warning">Rouvert</span>@elseif ($etat['retard'] && ($j?->status !== 'valide'))<span class="al-age is-danger">Délai dépassé</span>@elseif ($etat['proche'])<span class="al-age is-warning">Bientôt</span>@elseif ($etat['finPrevueDepassee'] && ! $j)<span class="al-age is-warning">Fin prévue dépassée</span>@endif
                                    </td>
                                    <td><span class="al-etat is-{{ $etat['ton'] }}">{{ $etat['libelle'] }}</span></td>
                                    <td class="al-action">
                                        @if ($action)
                                            <a href="{{ $url }}" class="btn btn-sm {{ $primaire ? 'primary' : '' }}">{{ $action }}</a>
                                        @else
                                            <span class="al-ferme"><x-ui-icon name="lock" /> Réouverture DSHN requise</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @empty
            <div class="al-empty-programme">
                <x-ui-icon name="file" />
                <div>
                    <strong>Aucune activité à justifier pour le moment</strong>
                    <p>Les activités à justifier sont celles de votre programme réaménagé. Elles apparaîtront ici dès que la DSHN aura validé ce programme et délivré votre quitus ; les pièces de chaque activité seront à déposer dans le délai indiqué sur le quitus, compté à partir de sa fin réelle.</p>
                </div>
            </div>
        @endforelse

        <h2 class="al-section-title">Vos justifications</h2>
        <section class="al-card" aria-label="Vos justifications">
            <div class="al-toolbar">
                <nav class="al-tabs" aria-label="Filtrer par état">
                    @foreach ($onglets as $cle => [$libelle, $nombre])
                        <a href="{{ $urlFiltre($cle) }}" @class(['al-tab', 'is-active' => $status === $cle, 'is-alert' => $cle === 'a_faire' && $nombre > 0]) @if ($status === $cle) aria-current="page" @endif>
                            {{ $libelle }} <span class="al-tab-count">{{ $nombre }}</span>
                        </a>
                    @endforeach
                </nav>
                @if ($montantValide > 0)
                    <p class="al-verse">Versé au rapport{{ $year ? ' '.$year : '' }} : <strong>{{ $fcfa($montantValide) }}</strong></p>
                @endif
            </div>

            <form method="GET" action="{{ route('activities.index') }}" class="al-filters" role="search">
                @if ($status !== 'tous')<input type="hidden" name="statut" value="{{ $status }}">@endif
                <div class="al-search">
                    <x-ui-icon name="search" />
                    <label class="sr-only" for="alRecherche">Rechercher une activité</label>
                    <input id="alRecherche" type="search" name="q" value="{{ $search }}" placeholder="Rechercher une activité…" autocomplete="off">
                </div>
                @if ($availableYears->isNotEmpty())
                    <label class="sr-only" for="alAnnee">Année</label>
                    <select id="alAnnee" name="annee" class="form-select al-year" data-auto-submit>
                        <option value="">Toutes les années</option>
                        @foreach ($availableYears as $annee)
                            <option value="{{ $annee }}" @selected((string) $year === (string) $annee)>{{ $annee }}</option>
                        @endforeach
                    </select>
                @endif
                <button type="submit" class="btn">Rechercher</button>
                @if ($search !== '' || $year)
                    <a href="{{ route('activities.index', $status !== 'tous' ? ['statut' => $status] : []) }}" class="al-reset">Effacer</a>
                @endif
            </form>

            @if ($activities->isEmpty())
                @if ($counts['total'] === 0 && $search === '' && ! $year)
                    <div class="al-empty">
                        <strong>Aucune justification pour le moment</strong>
                        <p>Justifiez les activités de votre programme réaménagé ci-dessus : chacune validée par la DGF alimente votre rapport d’activité.</p>
                    </div>
                @else
                    <div class="al-empty">
                        <strong>Aucune activité ne correspond</strong>
                        <p>Modifiez la recherche ou choisissez un autre onglet.</p>
                    </div>
                @endif
            @else
                <div class="al-table-wrap">
                    <table class="al-table">
                        <thead>
                            <tr>
                                <th scope="col">Activité</th>
                                <th scope="col">Période</th>
                                <th scope="col" class="is-amount">Montant</th>
                                <th scope="col">Justificatifs</th>
                                <th scope="col">Statut</th>
                                <th scope="col"><span class="sr-only">Ouvrir</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($activities as $activity)
                                @php $manque = $activity->documents_count === 0 && $activity->status !== 'valide'; @endphp
                                <tr data-href="{{ route('activities.show', $activity) }}">
                                    <td class="al-activity">
                                        <a href="{{ route('activities.show', $activity) }}" class="al-name cap-first">{{ $activity->designation ?: 'Activité sans intitulé' }}</a>
                                        <span class="al-axe">
                                            @if ($activity->axeNumber())<span class="al-chip">Axe {{ $activity->axeNumber() }}</span>@endif
                                            <span>{{ $activity->sous_axe_code }} · {{ $activity->sous_axe_label }}</span>
                                        </span>
                                    </td>
                                    <td class="al-period">{{ $periode($activity) ?? '-' }}</td>
                                    <td class="is-amount">{!! $activity->montant !== null ? e($fcfa($activity->montant)) : '<span class="al-muted">Non renseigné</span>' !!}</td>
                                    <td>
                                        @if ($activity->documents_count > 0)
                                            <span class="al-pieces">{{ $activity->documents_count }} {{ $activity->documents_count > 1 ? 'pièces' : 'pièce' }}</span>
                                        @elseif ($manque)
                                            <span class="al-pieces is-missing">Aucune pièce</span>
                                        @else
                                            <span class="al-muted">-</span>
                                        @endif
                                    </td>
                                    <td><x-status-badge :status="$activity->status" /></td>
                                    <td class="al-go" aria-hidden="true"><x-ui-icon name="arrow" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($activities->hasPages())
                    <div class="platform-pagination">{{ $activities->links() }}</div>
                @endif
            @endif
        </section>
    </div>
@endsection

@push('scripts')
    <script @nonce>
        (function () {
            'use strict';
            // Changer d'année relance la recherche.
            // Un changement de liste relance la recherche ; l'adresse ne garde que les filtres renseignés.
            document.querySelectorAll('[data-auto-submit]').forEach(select => {
                select.addEventListener('change', () => select.form.requestSubmit());
            });
            document.querySelectorAll('.al-filters').forEach(form => {
                form.addEventListener('submit', () => {
                    form.querySelectorAll('input[name], select[name]').forEach(champ => { if (champ.value === '') champ.disabled = true; });
                });
            });
            // Toute la ligne ouvre l'activité ; le lien reste la cible clavier.
            document.querySelectorAll('tr[data-href]').forEach(ligne => {
                ligne.addEventListener('click', event => {
                    if (event.target.closest('a, button') || window.getSelection().toString()) return;
                    window.location.href = ligne.dataset.href;
                });
            });
        })();
    </script>
@endpush
