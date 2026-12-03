@extends('layouts.dashboard', ['active' => 'campagnes'])

@section('title', 'Campagnes')

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/campagnes.css') }}">
@endpush

@section('content')
    @php
        $user = auth()->user();
        $fcfa = fn (?float $montant) => $montant !== null ? \App\Support\TableauDeBord::fcfaCourt($montant) : '-';
        $statut = fn ($campaign) => $campaign->statut === 'termine' ? ['Terminée', 'status-gain'] : ['En cours', 'status-neutral'];
    @endphp

    <x-page-heading title="Campagnes de subvention" eyebrow="Pilotage et répartition" description="Suivez chaque campagne, de la pondération des fédérations à la délivrance du quitus.">
        @if ($user->isDshn())
            <details class="campagne-nouvelle" @if ($errors->has('annee_n1')) open @endif data-campagne-nouvelle>
                <summary class="btn primary"><x-ui-icon name="plus" /> Nouvelle campagne</summary>
                <form method="POST" action="{{ route('campagnes.store') }}" class="campagne-nouvelle-panneau" aria-labelledby="campagneNouvelleTitre">
                    @csrf
                    <h2 id="campagneNouvelleTitre">Ouvrir une campagne</h2>
                    <p>Un nouveau cycle de répartition : la campagne N examine les rapports d’activité N-1 et finance les programmes budgétisés N.</p>
                    <label class="form-label" for="campaignYear">Année du programme budgétisé (N) <span class="required-mark">*</span></label>
                    <input id="campaignYear" type="number" name="annee_n1" class="form-input" min="2000" max="2100" value="{{ old('annee_n1', $anneeParDefaut) }}" required aria-describedby="campaignYearHint" @error('annee_n1') aria-invalid="true" @enderror>
                    @if ($anneesProposees->isNotEmpty())
                        <div class="campagne-annees" role="group" aria-label="Années disponibles">
                            @foreach ($anneesProposees as $annee => $programmes)
                                <button type="button" class="campagne-annee" data-annee="{{ $annee }}" aria-pressed="{{ (int) old('annee_n1', $anneeParDefaut) === $annee ? 'true' : 'false' }}">
                                    <strong>{{ $annee }}</strong>
                                    <small>{{ $programmes }} programme{{ $programmes > 1 ? 's' : '' }} validé{{ $programmes > 1 ? 's' : '' }}</small>
                                </button>
                            @endforeach
                        </div>
                    @endif
                    <p class="creation-hint" id="campaignYearHint">
                        @if ($anneesOuvertes->isNotEmpty())
                            Déjà ouverte{{ $anneesOuvertes->count() > 1 ? 's' : '' }} : {{ $anneesOuvertes->join(', ', ' et ') }}.
                        @endif
                        La pondération retiendra les fédérations dont le programme budgétisé de l’année est validé.
                    </p>
                    <div class="campagne-nouvelle-actions">
                        <button type="submit" class="btn primary">Créer la campagne</button>
                    </div>
                </form>
            </details>
        @endif
    </x-page-heading>

    @if ($courante)
        @php
            $synthese = $syntheses[$courante->id];
            [$statutLibelle, $statutTon] = $statut($courante);
            $terminee = $courante->statut === 'termine';
            $lien = route('campagnes.show', $courante).($presentation['canAct'] ? '#campaignWork' : '#campaignSummary');
        @endphp
        <section @class(['campagne-vedette', 'is-terminee' => $terminee, 'is-a-vous' => $presentation['canAct']]) aria-labelledby="campagneVedetteTitre">
            <div class="campagne-vedette-tete">
                <div>
                    <p class="campagne-vedette-sur">{{ $terminee ? 'Dernière campagne' : 'Campagne en cours' }}</p>
                    <h2 id="campagneVedetteTitre">Campagne {{ $courante->annee_n1 }} <span class="status-badge {{ $statutTon }}">{{ $statutLibelle }}</span></h2>
                    <p class="campagne-vedette-meta">Rapports d’activité {{ $courante->annee_n1 - 1 }} · Programmes budgétisés {{ $courante->annee_n1 }} · ouverte le {{ $courante->created_at?->format('d/m/Y') }}</p>
                </div>
                <span class="campagne-vedette-filigrane" aria-hidden="true">{{ $courante->annee_n1 }}</span>
            </div>

            <x-campaign-progress :campaign="$courante" />

            <div class="campagne-vedette-corps">
                <div class="campagne-etape">
                    <p class="campagne-etape-qui">
                        @if ($presentation['canAct'])<span class="campagne-pastille">À votre tour</span>@else<span>{{ $presentation['label'] }}</span>@endif
                        <span>· {{ $presentation['owner'] }}</span>
                    </p>
                    <h3>@unless ($terminee)Étape {{ $courante->etape }} sur 12 · @endunless{{ $terminee ? 'Campagne clôturée' : $courante->etapeLabel() }}</h3>
                    <p>{{ $presentation['instruction'] }}</p>
                    <a href="{{ $lien }}" class="btn primary">{{ $presentation['canAct'] ? 'Accéder à cette étape' : 'Ouvrir la campagne' }} <x-ui-icon name="arrow" /></a>
                </div>

                <dl class="campagne-chiffres">
                    <div>
                        <dt><x-ui-icon name="users" /> {{ $eligibles !== null ? 'Fédérations éligibles' : 'Fédérations retenues' }}</dt>
                        <dd>{{ $eligibles ?? $synthese['retenues'] }}</dd>
                        <small>{{ $eligibles !== null ? 'programme '.$courante->annee_n1.' validé' : 'dans la campagne' }}</small>
                    </div>
                    <div>
                        <dt><x-ui-icon name="scales" /> Pondération</dt>
                        @if ($synthese['notees'] !== null)
                            <dd>{{ $synthese['notees'] }} <span>/ {{ $synthese['retenues'] }}</span></dd>
                            <small>fédérations entièrement notées</small>
                        @else
                            <dd class="is-vide">-</dd>
                            <small>pas encore lancée</small>
                        @endif
                    </div>
                    <div>
                        <dt><x-ui-icon name="chart" /> Subvention</dt>
                        <dd>{{ $fcfa($synthese['montant']) }}</dd>
                        <small>{{ $synthese['montant_nature'] ?? 'pas encore répartie' }}</small>
                    </div>
                    <div>
                        <dt><x-ui-icon name="check" /> Quitus délivrés</dt>
                        <dd>{{ $synthese['quitus'] }} <span>/ {{ $synthese['retenues'] }}</span></dd>
                        @if ($synthese['retenues'])
                            <span class="campagne-jauge" role="img" aria-label="{{ $synthese['quitus'] }} quitus sur {{ $synthese['retenues'] }}"><span style="width: {{ round($synthese['quitus'] / $synthese['retenues'] * 100) }}%"></span></span>
                        @else
                            <small>aucune fédération retenue</small>
                        @endif
                    </div>
                </dl>
            </div>
        </section>
    @else
        <section class="campagne-vide">
            <span class="campagne-vide-icone" aria-hidden="true"><x-ui-icon name="calendar" /></span>
            <h2>Aucune campagne pour le moment</h2>
            <p>Une campagne ouvre le cycle de répartition d’une année : pondération des fédérations, catégorisation, répartition, arbitrage puis délivrance du quitus.</p>
            @if ($user->isDshn())
                <p>Utilisez <strong>Nouvelle campagne</strong> pour ouvrir la première.</p>
            @endif
        </section>
    @endif

    @if ($campaigns->count() > 1)
        <section class="card campagnes-historique" aria-labelledby="campagnesHistoriqueTitre">
            <div class="card-header">
                <h2 class="card-title" id="campagnesHistoriqueTitre">Toutes les campagnes</h2>
                <span class="campagnes-compte">{{ $campaigns->count() }} campagnes</span>
            </div>
            <div class="table-responsive">
                <table class="market-table campagnes-table">
                    <thead>
                        <tr>
                            <th scope="col">Campagne</th>
                            <th scope="col">Avancement</th>
                            <th scope="col" class="is-amount">Fédérations</th>
                            <th scope="col" class="is-amount">Subvention</th>
                            <th scope="col" class="is-amount">Quitus</th>
                            <th scope="col">Statut</th>
                            <th scope="col"><span class="sr-only">Action</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($campaigns as $campaign)
                            @php
                                $s = $syntheses[$campaign->id];
                                [$statutLibelle, $statutTon] = $statut($campaign);
                            @endphp
                            <tr @class(['is-courante' => $campaign->is($courante)])>
                                <td>
                                    <a href="{{ route('campagnes.show', $campaign) }}" class="table-link campagnes-annee">{{ $campaign->annee_n1 }}</a>
                                    <small class="campagnes-sous">Rapports {{ $campaign->annee_n1 - 1 }} · Programmes {{ $campaign->annee_n1 }}</small>
                                </td>
                                <td class="campagnes-avancement">
                                    <span class="campagne-jauge" aria-hidden="true"><span style="width: {{ $s['avancement'] }}%"></span></span>
                                    <small>{{ $campaign->statut === 'termine' ? 'Circuit parcouru' : 'Étape '.$campaign->etape.' · '.$campaign->etapeLabel() }}</small>
                                </td>
                                <td class="is-amount">{{ $campaign->allocations_count }}</td>
                                <td class="is-amount">{{ $fcfa($s['montant']) }}</td>
                                <td class="is-amount">{{ $s['retenues'] ? $s['quitus'].' / '.$s['retenues'] : '-' }}</td>
                                <td><span class="status-badge {{ $statutTon }}">{{ $statutLibelle }}</span></td>
                                <td class="campagnes-action is-actions">
                                    @if (\App\Support\BilanCampagne::disponible($campaign))<a href="{{ route('campagnes.bilan.pdf', $campaign) }}" class="btn btn-sm" title="Bilan de la campagne {{ $campaign->annee_n1 }} (PDF)">Bilan PDF</a>@endif
                                    <a href="{{ route('campagnes.show', $campaign) }}" class="btn btn-sm">Ouvrir</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset_versionne('js/campagnes.js') }}"></script>
@endpush
