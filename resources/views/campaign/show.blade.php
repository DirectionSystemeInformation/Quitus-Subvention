@extends('layouts.dashboard', ['active' => 'campagnes'])

@section('title', 'Campagne '.$campaign->annee_n1)

@php
    $user = auth()->user();

    // Le classement n'est un document qu'une fois les montants repartis.
    $repartitionEnregistree = $campaign->allocations->contains(fn ($allocation) => $allocation->montant_propose !== null);

    // Les montants ne sont definitifs qu'une fois le Ministre passe : c'est sa
    // validation qui reporte l'arbitrage en montant final.
    $repartitionValideeMinistre = $campaign->ministre_decision === 'valide';
@endphp

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <style>
        .repartition-bareme { display: grid; grid-template-columns: repeat(auto-fit, minmax(132px, 1fr)); gap: 12px; margin-bottom: 20px; }
    </style>
@endpush

@section('content')
    @php $presentation = \App\Support\CampaignPresentation::forUser($campaign, $user); @endphp
    <div class="campaign-workspace">
    <nav class="breadcrumb" aria-label="Fil d’Ariane"><a href="{{ route('campagnes.index') }}">← Campagnes</a><span class="breadcrumb-separator">/</span><span>{{ $campaign->annee_n1 }}</span></nav>
    <x-page-heading :title="'Campagne '.$campaign->annee_n1" eyebrow="Répartition des subventions" :description="'Rapports d’activité '.($campaign->annee_n1 - 1).' · Programmes budgétisés '.$campaign->annee_n1">
        <span class="status-badge {{ $presentation['complete'] ? 'status-gain' : 'status-neutral' }}">{{ $presentation['complete'] ? 'Terminée' : 'En cours' }}</span>
        @if ($campaign->etape >= 4 && $campaign->allocations->count() >= 2)
            <a href="{{ route('campagnes.comparer', $campaign) }}" class="btn btn-sm"><x-ui-icon name="users" /> Comparer des fédérations</a>
        @endif
        @if (\App\Support\BilanCampagne::disponible($campaign))
            <a href="{{ route('campagnes.bilan.pdf', $campaign) }}" class="btn btn-sm"><x-ui-icon name="file" /> Bilan de la campagne (PDF)</a>
        @endif
    </x-page-heading>
    <x-campaign-progress :campaign="$campaign" />
    <section class="campaign-guidance {{ $presentation['canAct'] ? 'is-actionable' : '' }}" aria-labelledby="campaignGuidanceTitle">
        <div><p class="platform-eyebrow">{{ $presentation['label'] }} · {{ $presentation['owner'] }}</p><h2 id="campaignGuidanceTitle">{{ $campaign->etapeLabel() }}</h2><p>{{ $presentation['instruction'] }}</p></div>
        <a class="btn {{ $presentation['canAct'] ? 'primary' : '' }}" href="{{ $presentation['canAct'] ? '#campaignWork' : '#campaignSummary' }}">{{ $presentation['canAct'] ? 'Accéder à cette étape' : 'Voir le récapitulatif' }} <x-ui-icon name="arrow" /></a>
    </section>
    <details class="campaign-detail-steps"><summary>Voir le circuit détaillé · étape {{ $campaign->etape }}</summary><ol start="3">@foreach (range(3, 12) as $step)<li @if ($step === (int) $campaign->etape) aria-current="step" @endif>{{ \App\Models\Campaign::labelForEtape($step) }}</li>@endforeach</ol></details>
    <div id="campaignWork">
    {{-- Étape 3 : Traitement --}}
    @if ($campaign->etape === 3 && $user->isDshn())
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Traitement des rapports reçus</h2>
            </div>
            <p class="strength-text">Cette action retient, pour la pondération, les fédérations actives dont le programme budgétisé {{ $campaign->annee_n1 }} est validé. Celles qui ont reçu un quitus {{ $campaign->annee_n1 - 1 }} doivent aussi avoir leur rapport d'activité {{ $campaign->annee_n1 - 1 }} validé ; les autres (nouvelles fédérations, ou non financées en {{ $campaign->annee_n1 - 1 }}) entrent avec leur seul programme.</p>
            @if ($apercu)
                <ul class="eligibilite-apercu">
                    <li><strong>{{ $apercu['retenues']->count() }}</strong> {{ $apercu['retenues']->count() > 1 ? 'fédérations seront retenues' : 'fédération sera retenue' }}@if ($apercu['sans_rapport']), dont {{ $apercu['sans_rapport'] }} sans rapport exigé (pas de quitus {{ $campaign->annee_n1 - 1 }})@endif.</li>
                    @if ($apercu['retenues']->isNotEmpty())
                        <li>{{ $apercu['retenues']->count() > 1 ? 'Fédérations retenues' : 'Fédération retenue' }} : {{ $apercu['retenues']->pluck('federation_name')->join(', ', ' et ') }}.</li>
                    @endif
                    @if ($apercu['rapport_attendu']->isNotEmpty())
                        <li class="is-attention">En attente de leur rapport d'activité {{ $campaign->annee_n1 - 1 }} validé : {{ $apercu['rapport_attendu']->pluck('federation_name')->join(', ', ' et ') }}. {{ $apercu['rapport_attendu']->count() > 1 ? 'Elles ne seront pas retenues' : 'Elle ne sera pas retenue' }} si vous lancez la pondération maintenant.</li>
                    @endif
                </ul>
            @endif
            <form method="POST" action="{{ route('campagnes.traitement', $campaign) }}" class="btn-group">
                @csrf
                <button type="submit" class="btn primary">Lancer la pondération</button>
            </form>
        </div>
    @endif

    {{-- Étape 4 : Pondération --}}
    @if ($campaign->etape === 4 && $user->isDshn())
        @php
            $nbCriteres = count($criteres);
            $avancement = fn ($allocation) => count(array_filter($allocation->criteres_scores ?? [], fn ($score) => $score !== null && $score !== ''));
            $completes = $campaign->allocations->filter(fn ($allocation) => $avancement($allocation) === $nbCriteres)->count();
            $aPonderer = $campaign->allocations->sortBy(fn ($allocation) => $allocation->federation->federation_name, SORT_NATURAL | SORT_FLAG_CASE);
            // Aide à la pondération : écarts importants entre les notes et les propositions enregistrées.
            $maxParCritere = collect($criteres)->pluck('max', 'slug')->all();
            $libelleCritere = collect($criteres)->pluck('label', 'slug');
        @endphp
        <div class="card ponderation-list-card" id="ponderation" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Pondération des activités</h2>
            </div>
            @if ($campaign->allocations->isEmpty())
                <x-empty-state icon="list" title="Aucune fédération retenue pour cette campagne." />
            @else
                <div class="ponderation-list-head">
                    <p>Fédérations prêtes pour la pondération : ouvrez-en une pour la noter. <strong>{{ $completes }} sur {{ $campaign->allocations->count() }}</strong> {{ $completes > 1 ? 'sont entièrement notées' : 'est entièrement notée' }}.</p>
                    <div class="al-progress" role="img" aria-label="{{ $completes }} sur {{ $campaign->allocations->count() }} fédérations notées"><span style="width: {{ round($completes / max(1, $campaign->allocations->count()) * 100) }}%"></span></div>
                </div>
                <div class="table-responsive">
                    <table class="market-table ponderation-list" data-pagination="10">
                        <thead>
                            <tr>
                                <th scope="col">Fédération</th>
                                <th scope="col">Avancement</th>
                                <th scope="col" class="is-amount">Score</th>
                                <th scope="col">Écart avec les propositions</th>
                                <th scope="col">Catégorie</th>
                                <th scope="col"><span class="sr-only">Action</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($aPonderer as $allocation)
                                @php
                                    $faits = $avancement($allocation);
                                    [$etat, $ton] = match (true) {
                                        $faits === 0 => ['À pondérer', 'status-muted'],
                                        $faits < $nbCriteres => ['En cours', 'status-neutral'],
                                        default => ['Notée', 'status-gain'],
                                    };
                                    $lien = route('campagnes.ponderation.federation', [$campaign, $allocation]);
                                @endphp
                                <tr data-href="{{ $lien }}">
                                    <td>
                                        <a href="{{ $lien }}" class="table-link">{{ $allocation->federation->federation_name }}</a>
                                        <small class="ponderation-list-arrete">Arrêté n° {{ $allocation->federation->arrete_numero ?: 'non renseigné' }}</small>
                                    </td>
                                    <td><span class="status-badge {{ $ton }}">{{ $etat }}</span> <small class="ponderation-list-count">{{ $faits }} / {{ $nbCriteres }} critères</small></td>
                                    <td class="is-amount">{{ $faits ? (0 + $allocation->score_total).' / '.(0 + $pointsMax) : '-' }}</td>
                                    <td class="ponderation-ecart">
                                        @php
                                            $comparables = $faits && $allocation->criteres_propositions
                                                ? collect($maxParCritere)->keys()->filter(fn ($slug) => ($allocation->criteres_scores[$slug] ?? null) !== null && ($allocation->criteres_propositions[$slug] ?? null) !== null)
                                                : collect();
                                            $ecarts = $comparables->isNotEmpty() ? \App\Support\PropositionPonderation::ecarts($allocation, $maxParCritere) : [];
                                            $commentes = count(array_intersect($ecarts, array_keys($allocation->criteres_commentaires ?? [])));
                                        @endphp
                                        @if ($comparables->isEmpty())
                                            -
                                        @elseif ($ecarts)
                                            <span class="ecart-badge is-ecart" title="{{ collect($ecarts)->map(fn ($slug) => $libelleCritere[$slug] ?? $slug)->implode(' · ') }}">{{ count($ecarts) }} écart{{ count($ecarts) > 1 ? 's' : '' }} important{{ count($ecarts) > 1 ? 's' : '' }}</span>
                                            <small>{{ $commentes ? $commentes.' commenté'.($commentes > 1 ? 's' : '') : 'sans commentaire' }}</small>
                                        @else
                                            <span class="ecart-badge is-ok">✓ conforme</span>
                                            <small>écart moyen {{ \App\Support\PropositionPonderation::nb($comparables->avg(fn ($slug) => abs((float) $allocation->criteres_scores[$slug] - (float) $allocation->criteres_propositions[$slug]))) }}</small>
                                        @endif
                                    </td>
                                    <td>{{ $faits && $allocation->score_total > 0 ? $allocation->categorie_ajustee : '-' }}</td>
                                    <td class="ponderation-list-action"><a href="{{ $lien }}" class="btn btn-sm {{ $faits < $nbCriteres ? 'primary' : '' }}">{{ $faits === 0 ? 'Pondérer' : ($faits < $nbCriteres ? 'Reprendre' : 'Modifier') }}</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($campaign->allocations->contains(fn ($allocation) => filled($allocation->criteres_scores)))
                    <div class="btn-group" style="margin-top: 12px;">
                        <button type="button" class="btn info js-open-modal" data-modal="ponderationGrilleModal"><x-ui-icon name="file" /> Pondération par activité par fédération</button>
                        <button type="button" class="btn info js-open-modal" data-modal="ponderationRecapModal"><x-ui-icon name="file" /> Récapitulatif par rubrique par fédération</button>
                    </div>
                @endif

                <form method="POST" action="{{ route('campagnes.ponderation.confirm', $campaign) }}" data-campaign-advance data-confirm="{{ $completes < $campaign->allocations->count() ? (($n = $campaign->allocations->count() - $completes) > 1 ? $n.' fédérations n’ont pas tous leurs critères renseignés' : '1 fédération n’a pas tous ses critères renseignés').' : les critères vides comptent 0. ' : '' }}Confirmer les scores enregistrés et calculer les catégories ?" class="btn-group" style="margin-top: 12px;">
                    @csrf
                    <button type="submit" class="btn primary">Valider la pondération et calculer les catégories</button>
                </form>
            @endif
        </div>
    @endif

    {{-- Étape 5 et suivantes : documents de référence de la campagne --}}
    @if ($campaign->etape >= 5 && $user->isDshn() && $campaign->allocations->isNotEmpty())
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">{{ $campaign->etape === 5 ? 'Catégorisation des fédérations' : 'Documents de la campagne' }}</h2>
            </div>
            <p class="strength-text" style="margin-bottom: 16px;">
                @if ($campaign->etape === 5)
                    Les catégories sont calculées à partir du score de pondération, sur {{ 0 + $pointsMax }} points. Consultez le détail avant de confirmer.
                @else
                    Les tableaux de référence de la campagne, consultables et téléchargeables au format Excel.
                @endif
            </p>

            <div class="btn-group">
                <button type="button" class="btn info js-open-modal" data-modal="ponderationGrilleModal"><x-ui-icon name="file" /> Pondération par activité par fédération</button>
                <button type="button" class="btn info js-open-modal" data-modal="ponderationRecapModal"><x-ui-icon name="file" /> Récapitulatif par rubrique par fédération</button>
                @if ($repartitionEnregistree)
                    <button type="button" class="btn info js-open-modal" data-modal="classementModal"><x-ui-icon name="file" /> Classement et montant proposé par fédération</button>
                @endif
                @if ($repartitionValideeMinistre)
                    <button type="button" class="btn info js-open-modal" data-modal="repartitionDefinitiveModal"><x-ui-icon name="file" /> Répartition définitive par fédération</button>
                @endif
            </div>

            @if ($campaign->etape === 5)
                <form method="POST" action="{{ route('campagnes.categorisation.confirm', $campaign) }}" class="btn-group" style="margin-top: 16px;">
                    @csrf
                    <button type="submit" class="btn primary">Confirmer et passer à la répartition</button>
                </form>
            @endif
        </div>
    @elseif ($campaign->etape === 5 && $user->isDshn())
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Catégorisation des fédérations</h2>
            </div>
            <x-empty-state icon="users" title="Aucune fédération retenue pour cette campagne." :compact="true" />
            <form method="POST" action="{{ route('campagnes.categorisation.confirm', $campaign) }}" class="btn-group" style="margin-top: 16px;">
                @csrf
                <button type="submit" class="btn primary">Confirmer et passer à la répartition</button>
            </form>
        </div>
    @endif

    {{-- Étape 6 : Répartition --}}
    @if ($campaign->etape === 6 && $user->isDshn())
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Répartition de la subvention</h2>
            </div>
            <p class="strength-text">Définissez le montant attribué à chaque catégorie ajustée ; le montant proposé de chaque fédération en est déduit automatiquement.</p>
            <div class="simulateur" data-simulateur hidden>
                <h3 class="simulateur-titre">Simulateur de répartition</h3>
                <p class="strength-text">Indiquez l’enveloppe disponible : le barème est ajusté en gardant les écarts entre catégories (sans barème, chaque palier pèse un de plus que le précédent), les surcharges manuelles restant à part. Les montants proposés se mettent à jour pendant la saisie ; rien n’est enregistré avant « Enregistrer la répartition ».</p>
                <div class="simulateur-ligne">
                    <div class="form-group">
                        <label class="form-label" for="simulateurEnveloppe">Enveloppe à répartir (FCFA)</label>
                        <input id="simulateurEnveloppe" type="text" inputmode="numeric" class="form-input" autocomplete="off" data-simulateur-enveloppe>
                    </div>
                    <button type="button" class="btn" data-simulateur-ajuster>Ajuster le barème à l’enveloppe</button>
                </div>
                <p class="simulateur-bilan" role="status" aria-live="polite" data-simulateur-bilan></p>
            </div>
            <form method="POST" action="{{ route('campagnes.repartition.update', $campaign) }}" data-campaign-edit>
                @csrf
                <div class="repartition-bareme">
                    @foreach ($paliers as $palier)
                        <div class="form-group">
                            <label class="form-label" for="bareme-{{ $loop->index }}">{{ $palier }} · FCFA</label>
                            <input id="bareme-{{ $loop->index }}" type="number" name="bareme[{{ $palier }}]" class="form-input" min="0" step="1000"
                                value="{{ old('bareme.'.$palier, $campaign->bareme_repartition[$palier] ?? '') }}">
                        </div>
                    @endforeach
                </div>

                <x-classement-federations :allocations="$campaign->allocations" :avec-surcharge="true" />

                <div class="btn-group">
                    <p data-campaign-save-state role="status">Enregistrez avant de poursuivre.</p><button type="submit" class="btn primary">Enregistrer la répartition</button>
                </div>
            </form>
            <form method="POST" action="{{ route('campagnes.submit-dg', $campaign) }}" data-campaign-advance class="btn-group" style="margin-top: 12px;"
                data-confirm="Soumettre la répartition au Directeur Général ? Elle ne pourra plus être modifiée tant qu’il ne l’aura pas examinée.">
                @csrf
                <button type="submit" class="btn">Soumettre au Directeur Général</button>
            </form>
        </div>
    @endif

    {{-- Étape 7 : Pré-validation DG --}}
    @if ($campaign->etape === 7)
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Pré-validation du Directeur Général</h2>
            </div>
            @if ($campaign->dg_rejection_reason && $campaign->dg_decision === 'rejete')
                <p class="strength-text" style="color: var(--color-danger, #E5484D);">Précédent motif de rejet : {{ $campaign->dg_rejection_reason }}</p>
            @endif
            @if ($user->isDg())
                <div class="btn-group">
                    <form method="POST" action="{{ route('campagnes.dg.validate', $campaign) }}">
                        @csrf
                        <button type="submit" class="btn primary">Valider la répartition</button>
                    </form>
                    <button type="button" class="btn danger js-reject-reason" data-action="{{ route('campagnes.dg.reject', $campaign) }}">Rejeter</button>
                </div>
            @else
                <p class="strength-text">En attente de la décision du Directeur Général.</p>
            @endif
        </div>
    @endif

    {{-- Étape 8 : Arbitrage --}}
    @if ($campaign->etape === 8 && $user->isComiteArbitrage())
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Arbitrage de la répartition</h2>
            </div>
            @if ($campaign->ministre_rejection_reason && $campaign->ministre_decision === 'rejete')
                <p class="strength-text" style="color: var(--color-danger, #E5484D);">Précédent motif de rejet du Ministre : {{ $campaign->ministre_rejection_reason }}</p>
            @endif
            <form method="POST" action="{{ route('campagnes.arbitrage.update', $campaign) }}" data-campaign-edit>
                @csrf
                <div class="table-responsive" tabindex="0" role="region" aria-label="Tableau de campagne : défilement horizontal">
                <table class="market-table" data-pagination="10">
                    <thead>
                        <tr>
                            <th>Fédération</th>
                            <th>Catégorie</th>
                            <th>Score {{ $campaign->annee_n1 }}</th>
                            @if ($precedente['annee'])<th>Subvention {{ $precedente['annee'] }}</th>@endif
                            <th>Montant proposé</th>
                            <th>Montant arbitré</th>
                            <th><span class="sr-only">Historique</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($campaign->allocations as $allocation)
                            @php
                                $avant = $precedente['parFederation']->get($allocation->user_id);
                                $scoreAvant = $avant && (float) $avant->score_total > 0 ? (float) $avant->score_total : null;
                                $ecartScore = $scoreAvant !== null ? round((float) $allocation->score_total - $scoreAvant, 1) : null;
                            @endphp
                            <tr>
                                <td>{{ $allocation->federation->federation_name }}</td>
                                <td>{{ $allocation->categorie_ajustee === 'NON_CLASSEE' ? 'Non classée' : ($allocation->categorie_ajustee ?? '-') }}</td>
                                <td class="evolution-cellule">
                                    {{ \App\Support\EvolutionFederation::nb((float) $allocation->score_total) }}
                                    @if ($ecartScore !== null)
                                        <span @class(['evolution-tendance', 'is-hausse' => $ecartScore > 0, 'is-baisse' => $ecartScore < 0, 'is-stable' => $ecartScore == 0])>{{ $ecartScore > 0 ? '↑ +'.\App\Support\EvolutionFederation::nb($ecartScore) : ($ecartScore < 0 ? '↓ −'.\App\Support\EvolutionFederation::nb(abs($ecartScore)) : '=') }}</span>
                                        <small>{{ \App\Support\EvolutionFederation::nb($scoreAvant) }} en {{ $precedente['annee'] }}</small>
                                    @elseif ($precedente['annee'])
                                        <small>non notée en {{ $precedente['annee'] }}</small>
                                    @endif
                                </td>
                                @if ($precedente['annee'])
                                    <td class="evolution-cellule">{{ $avant?->montant_final !== null ? \App\Support\TableauDeBord::fcfaCourt((float) $avant->montant_final) : '-' }}<small>{{ ! $avant ? 'non retenue' : ($avant->montant_final !== null ? 'montant final' : 'aucune subvention') }}</small></td>
                                @endif
                                <td>{{ $allocation->montant_propose !== null ? number_format($allocation->montant_propose, 0, ',', ' ').' FCFA' : '-' }}</td>
                                <td>
                                    <input aria-label="Montant arbitré pour {{ $allocation->federation->federation_name }} en FCFA" type="text" inputmode="numeric" name="montants[{{ $allocation->id }}]" class="form-input js-money-input" autocomplete="off"
                                        value="{{ old('montants.'.$allocation->id, ($m = $allocation->montant_arbitre ?? $allocation->montant_propose) !== null ? (int) round((float) $m) : '') }}">
                                </td>
                                <td class="is-actions"><a href="{{ route('campagnes.evolution', [$campaign, $allocation]) }}" class="btn btn-sm evolution-btn" data-evolution aria-label="Historique de {{ $allocation->federation->federation_name }}"><x-ui-icon name="chart" /> Historique</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
                <div class="btn-group">
                    <p data-campaign-save-state role="status">Enregistrez avant de poursuivre.</p><button type="submit" class="btn primary">Enregistrer l'arbitrage</button>
                </div>
            </form>
            <form method="POST" action="{{ route('campagnes.arbitrage.finalize', $campaign) }}" data-campaign-advance class="btn-group" style="margin-top: 12px;"
                data-confirm="Finaliser l'arbitrage et soumettre au Ministre ?">
                @csrf
                <button type="submit" class="btn">Finaliser l'arbitrage</button>
            </form>
        </div>
    @endif

    {{-- Étape 9 : Validation Ministre --}}
    @if ($campaign->etape === 9)
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Validation du Ministre</h2>
            </div>
            @if ($user->isMinistre())
                <div class="btn-group">
                    <form method="POST" action="{{ route('campagnes.ministre.validate', $campaign) }}"
                        data-confirm="Valider définitivement la répartition de la subvention pour {{ $campaign->annee_n1 }} ?">
                        @csrf
                        <button type="submit" class="btn primary">Valider la répartition</button>
                    </form>
                    <button type="button" class="btn danger js-reject-reason" data-action="{{ route('campagnes.ministre.reject', $campaign) }}">Rejeter</button>
                </div>
            @else
                <p class="strength-text">En attente de la décision du Ministre.</p>
            @endif
        </div>
    @endif

    {{-- Étape 10 : Session d'arbitrage --}}
    @if ($campaign->etape === 10 && $user->isComiteArbitrage())
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Session d'arbitrage avec les fédérations</h2>
            </div>
            <form method="POST" action="{{ route('campagnes.session.organize', $campaign) }}" class="form-grid">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="sessionDate">Date de la session</label>
                    <input id="sessionDate" value="{{ old('session_arbitrage_date') }}" type="date" name="session_arbitrage_date" class="form-input" required>
                </div>
                <div class="form-group full-width">
                    <button type="submit" class="btn primary">Marquer la session comme organisée</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Étape 11+ : Réception des réaménagements et délivrance du quitus --}}
    @if ($campaign->etape >= 11 && $user->isDshn())
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header">
                <h2 class="card-title">Programmes réaménagés et délivrance du quitus</h2>
            </div>
            @php $sessionReamenage = \App\Support\Delais::session(\App\Support\PeriodeSaisie::PROGRAMME_REAMENAGE, $campaign->annee_n1); @endphp
            @if ($campaign->statut !== 'termine')
                <p @class(['session-rappel', 'is-ouverte' => $sessionReamenage?->estOuverte()])>
                    @if ($sessionReamenage)
                        Session de dépôt du programme réaménagé {{ $campaign->annee_n1 }} : du {{ $sessionReamenage->ouvre_le->format('d/m/Y') }} au {{ $sessionReamenage->ferme_le->format('d/m/Y') }} ({{ $sessionReamenage->etat() }}).
                    @else
                        Aucune session de dépôt du programme réaménagé {{ $campaign->annee_n1 }} : les fédérations ne peuvent pas encore le saisir.
                    @endif
                    <a href="{{ role_route('delais.index') }}">{{ $sessionReamenage ? 'Modifier' : 'Fixer la session' }}</a>
                </p>
            @endif
            <div class="table-responsive" tabindex="0" role="region" aria-label="Tableau de campagne : défilement horizontal">
            <table class="market-table" data-pagination="10">
                <thead>
                    <tr>
                        <th>Fédération</th>
                        <th>Montant final</th>
                        <th>Réaménagement</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($campaign->allocations as $allocation)
                        @php $reamenage = $allocation->federation->reports->first(); @endphp
                        <tr>
                            <td>{{ $allocation->federation->federation_name }}</td>
                            <td>{{ $allocation->montant_final !== null ? number_format($allocation->montant_final, 0, ',', ' ').' FCFA' : '-' }}</td>
                            <td>
                                @if ($reamenage)
                                    <x-status-badge :status="$reamenage->status" />
                                @else
                                    <x-status-badge status="manquant" />
                                @endif
                            </td>
                            <td>
                                @if ($allocation->quitus_delivered_at)
                                    <a href="{{ route('campagnes.quitus.download', [$campaign, $allocation->federation]) }}" class="security-btn info"><x-ui-icon name="download" /> Télécharger le quitus</a>
                                    <a href="{{ route('campagnes.quitus.prepare', [$campaign, $allocation->federation]) }}" class="security-btn">Détail</a>
                                @elseif ($reamenage && $reamenage->status === 'valide')
                                    <a href="{{ route('campagnes.quitus.prepare', [$campaign, $allocation->federation]) }}" class="security-btn primary">Préparer le quitus</a>
                                @else
                                    <span class="strength-text">En attente du réaménagement</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </div>
    @endif

    </div>
    {{-- Tableau récapitulatif, toujours visible --}}
    <div class="card" id="campaignSummary">
        <div class="card-header">
            <h2 class="card-title">Récapitulatif des fédérations</h2>
        </div>
        @if ($campaign->allocations->isEmpty())
            <x-empty-state icon="users" title="Aucune fédération retenue pour cette campagne." />
        @else
            <div class="table-responsive" tabindex="0" role="region" aria-label="Tableau de campagne : défilement horizontal">
            <table class="market-table" data-pagination="10">
                <thead>
                    <tr>
                        <th>Fédération</th>
                        <th>Score</th>
                        <th>Catégorie</th>
                        <th>Montant proposé</th>
                        <th>Montant arbitré</th>
                        <th>Montant final</th>
                        <th>Quitus</th>
                        <th><span class="sr-only">Dossier</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($campaign->allocations as $allocation)
                        <tr>
                            <td>{{ $allocation->federation->federation_name }}</td>
                            <td>{{ $allocation->score_total ?? '-' }}</td>
                            <td>{{ $allocation->categorie_ajustee === 'NON_CLASSEE' ? 'Non classée' : ($allocation->categorie_ajustee ?? '-') }}</td>
                            <td>{{ $allocation->montant_propose !== null ? number_format($allocation->montant_propose, 0, ',', ' ').' FCFA' : '-' }}</td>
                            <td>{{ $allocation->montant_arbitre !== null ? number_format($allocation->montant_arbitre, 0, ',', ' ').' FCFA' : '-' }}</td>
                            <td>{{ $allocation->montant_final !== null ? number_format($allocation->montant_final, 0, ',', ' ').' FCFA' : '-' }}</td>
                            <td>{{ $allocation->quitus_delivered_at ? 'Délivré' : '-' }}</td>
                            <td class="is-actions"><a href="{{ route('campagnes.evolution', [$campaign, $allocation]) }}" class="btn btn-sm evolution-btn" data-evolution aria-label="Historique de {{ $allocation->federation->federation_name }}"><x-ui-icon name="chart" /> Historique</a> <a href="{{ route('campagnes.dossier.pdf', [$campaign, $allocation]) }}" class="btn btn-sm" title="Dossier complet de {{ $allocation->federation->federation_name }} (PDF)"><x-ui-icon name="download" /> Dossier PDF</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>
    {{-- Grille officielle, en consultation : elle reprend les scores enregistrés,
         pas ceux en cours de saisie. --}}
    @if ($campaign->etape >= 4 && $user->isDshn() && $campaign->allocations->isNotEmpty())
        <div class="modal-overlay js-table-modal" id="ponderationGrilleModal" role="dialog" aria-modal="true" aria-labelledby="ponderationGrilleTitre">
            <div class="modal-box modal-box-large">
                <div class="modal-head">
                    <h3 id="ponderationGrilleTitre">Pondération par activité par fédération</h3>
                    <div class="modal-head-actions">
                        <a href="{{ route('campagnes.ponderation.export', $campaign) }}" class="btn btn-sm info"><x-ui-icon name="download" /> Télécharger en Excel</a>
                        <button type="button" class="btn btn-sm js-close-modal">Fermer</button>
                    </div>
                </div>
                <x-ponderation-grille :rubriques="$rubriques" :allocations="$campaign->allocations" :points-max="$pointsMax" />
            </div>
        </div>

        <div class="modal-overlay js-table-modal" id="ponderationRecapModal" role="dialog" aria-modal="true" aria-labelledby="ponderationRecapTitre">
            <div class="modal-box modal-box-large">
                <div class="modal-head">
                    <h3 id="ponderationRecapTitre">Récapitulatif par rubrique par fédération</h3>
                    <div class="modal-head-actions">
                        <a href="{{ route('campagnes.recap.export', $campaign) }}" class="btn btn-sm info"><x-ui-icon name="download" /> Télécharger en Excel</a>
                        <button type="button" class="btn btn-sm js-close-modal">Fermer</button>
                    </div>
                </div>
                <x-ponderation-recap :rubriques="$rubriques" :lignes="$recapLignes" :points-max="$pointsMax" />
            </div>
        </div>

        @if ($repartitionEnregistree)
            <div class="modal-overlay js-table-modal" id="classementModal" role="dialog" aria-modal="true" aria-labelledby="classementTitre">
                <div class="modal-box modal-box-large">
                    <div class="modal-head">
                        <h3 id="classementTitre">Classement et montant proposé par fédération</h3>
                        <div class="modal-head-actions">
                            <a href="{{ route('campagnes.classement.export', $campaign) }}" class="btn btn-sm info"><x-ui-icon name="download" /> Télécharger en Excel</a>
                            <button type="button" class="btn btn-sm js-close-modal">Fermer</button>
                        </div>
                    </div>
                    <x-classement-federations :allocations="$campaign->allocations" />
                </div>
            </div>
        @endif

        @if ($repartitionValideeMinistre)
            <div class="modal-overlay js-table-modal" id="repartitionDefinitiveModal" role="dialog" aria-modal="true" aria-labelledby="repartitionDefinitiveTitre">
                <div class="modal-box modal-box-large">
                    <div class="modal-head">
                        <h3 id="repartitionDefinitiveTitre">Répartition définitive par fédération</h3>
                        <div class="modal-head-actions">
                            <a href="{{ route('campagnes.repartition-definitive.export', $campaign) }}" class="btn btn-sm info"><x-ui-icon name="download" /> Télécharger en Excel</a>
                            <button type="button" class="btn btn-sm js-close-modal">Fermer</button>
                        </div>
                    </div>
                    <p class="strength-text" style="margin-bottom: 16px;">
                        Validée par le Ministre le {{ optional($campaign->ministre_decided_at)->locale('fr')->translatedFormat('d F Y') }}.
                    </p>
                    <x-classement-federations :allocations="$campaign->allocations" :avec-montants-finaux="true" />
                </div>
            </div>
        @endif
    @endif
    </div>
    {{-- Historique d'une fédération : panneau chargé à la demande (js/evolution.js). --}}
    <dialog class="evolution-dialog" id="evolutionDialog" aria-labelledby="evolutionDialogTitre">
        <div data-evolution-contenu></div>
    </dialog>
@endsection

@push('scripts')
    <script src="{{ asset_versionne('js/campaign-workspace.js') }}"></script>
    <script src="{{ asset_versionne('js/evolution.js') }}"></script>
    @if ($campaign->etape === 6 && $user->isDshn())<script src="{{ asset_versionne('js/repartition-simulateur.js') }}"></script>@endif
    <script @nonce>
        // Pondération : toute la ligne ouvre la page de la fédération ; le lien reste la cible clavier.
        document.querySelectorAll('.ponderation-list tr[data-href]').forEach(ligne => {
            ligne.addEventListener('click', event => {
                if (event.target.closest('a, button') || window.getSelection().toString()) return;
                window.location.href = ligne.dataset.href;
            });
        });
    </script>
    <script @nonce>
        (function () {
            // Tableaux de reference consultes en modale.
            const ouvrir = (modale) => { modale.classList.add('active'); document.body.style.overflow = 'hidden'; };
            const fermer = (modale) => { modale.classList.remove('active'); document.body.style.overflow = ''; };

            document.querySelectorAll('.js-open-modal').forEach(function (bouton) {
                bouton.addEventListener('click', function () {
                    const modale = document.getElementById(bouton.dataset.modal);
                    if (modale) ouvrir(modale);
                });
            });

            document.querySelectorAll('.modal-overlay.js-table-modal').forEach(function (modale) {
                modale.querySelectorAll('.js-close-modal').forEach((bouton) => bouton.addEventListener('click', () => fermer(modale)));
                modale.addEventListener('click', function (e) {
                    if (e.target === modale) fermer(modale);
                });
            });

            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') return;
                document.querySelectorAll('.modal-overlay.js-table-modal.active').forEach(fermer);
            });

        })();
    </script>
@endpush
