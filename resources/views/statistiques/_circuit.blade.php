{{-- Onglet « Délais du circuit » : durée des étapes de la campagne, examen des documents (DSHN) et des justifications
     (DGF), renvois et dépôts de dernière minute. $circuit : AnalyseCircuit::pour() ; $seulementDgf : page de la DGF. --}}
@use('App\Support\AnalyseBudgetaire')
@use('App\Support\AnalyseCircuit')
@php
    $seulementDgf ??= false;
    $j = $circuit['justifications'];
@endphp

@unless ($seulementDgf)
    <section class="budget-section" aria-labelledby="etapesTitre">
        <header class="budget-tete">
            <div>
                <h2 id="etapesTitre">Étapes de la campagne {{ $annee }}</h2>
                <p>Le temps passé à chaque étape du circuit, de l’ouverture de la campagne à la délivrance des quitus.</p>
            </div>
            @if ($circuit['etapes']->isNotEmpty())
                <div class="budget-tete-actions"><span>{{ AnalyseCircuit::duree($circuit['etapes']->first()['total']) }} au total{{ $circuit['etapes']->contains('en_cours', true) ? ' à ce jour' : '' }}</span></div>
            @endif
        </header>
        @if ($circuit['etapes']->isEmpty())
            <div class="dash-empty"><i class="bi bi-hourglass-split" aria-hidden="true"></i>{{ $circuit['campagne'] ? 'Aucune étape datée pour cette campagne.' : 'Aucune campagne '.$annee.'.' }}</div>
        @else
            <ol class="circuit-etapes">
                @foreach ($circuit['etapes'] as $e)
                    <li @class(['circuit-etape', 'is-en-cours' => $e['en_cours']])>
                        <span class="circuit-libelle"><b>{{ $e['etape'] }}.</b> {{ $e['libelle'] }}@if ($e['passages'] > 1)<small>{{ $e['passages'] }} passages</small>@endif</span>
                        <span class="circuit-piste" aria-hidden="true">@foreach ($e['segments'] as $s)<span data-gauche="{{ min(98.5, round($s['decalage'], 2)) }}" data-largeur="{{ max(1.5, min(100 - $s['decalage'], round($s['largeur'], 2))) }}"></span>@endforeach</span>
                        <strong class="circuit-duree">{{ AnalyseCircuit::duree($e['jours']) }}{{ $e['en_cours'] ? ' (en cours)' : '' }}</strong>
                    </li>
                @endforeach
            </ol>
            <p class="budget-note">{{ $circuit['etapes']->first()['source'] === 'journal' ? 'Durées reconstituées d’après le journal d’activité (campagne antérieure au suivi des étapes).' : 'Durées enregistrées à chaque changement d’étape.' }} Une étape à plusieurs passages a été reprise, par exemple après un renvoi du DG ou du Ministre.</p>
        @endif
    </section>

    <section class="budget-section" aria-labelledby="examenTitre">
        <header class="budget-tete">
            <div>
                <h2 id="examenTitre">Examen des documents par la DSHN</h2>
                <p>Du dépôt par la fédération à la décision (validation ou renvoi pour correction), d’après le journal d’activité.</p>
            </div>
        </header>
        @if (! $circuit['documents'])
            <div class="dash-empty"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Aucun document transmis pour la campagne {{ $annee }}.</div>
        @else
            <div class="table-responsive">
                <table class="market-table stats-table budget-table" data-pagination="non">
                    <caption class="sr-only">Délais d’examen et renvois par type de document, campagne {{ $annee }}</caption>
                    <thead>
                        <tr><th scope="col">Document</th><th scope="col" class="is-amount">Transmis</th><th scope="col" class="is-amount">Délai moyen d’examen</th><th scope="col" class="is-amount">Plus long</th><th scope="col" class="is-amount">Renvoyés au moins une fois</th><th scope="col" class="is-amount">Allers-retours</th><th scope="col" class="is-amount">En attente</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($circuit['documents'] as $type => $d)
                            <tr>
                                <td>{{ $d['libelle'] }} {{ $type === 'rapport_activite' ? $annee - 1 : $annee }}</td>
                                <td class="is-amount">{{ $d['transmis'] }}</td>
                                <td class="is-amount">{{ AnalyseCircuit::duree($d['delai_moyen']) }}</td>
                                <td class="is-amount">{{ AnalyseCircuit::duree($d['delai_max']) }}</td>
                                <td class="is-amount">{{ $d['renvoyes'] }} <small class="stats-sous-inline">{{ AnalyseBudgetaire::pct($d['part_renvoyes']) }}</small></td>
                                <td class="is-amount">{{ $d['allers_retours'] !== null ? \App\Support\EvolutionFederation::nb($d['allers_retours']).' en moyenne' : '-' }}@if ($d['renvois_max'] > 1) <small class="stats-sous-inline">jusqu’à {{ $d['renvois_max'] }}</small>@endif</td>
                                <td class="is-amount">{{ $d['en_attente'] }}@if ($d['attente_max'] !== null) <small class="stats-sous-inline">depuis {{ $d['attente_max'] }} j au plus</small>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($circuit['lignes_signalees'])
                <h3 class="budget-sous-titre">Sous-axes les plus souvent signalés lors des renvois</h3>
                <ol class="circuit-signalees">
                    @foreach ($circuit['lignes_signalees'] as $sousAxe => $nombre)<li><span>{{ $sousAxe }}</span><b>{{ $nombre }} {{ $nombre > 1 ? 'lignes signalées' : 'ligne signalée' }}</b></li>@endforeach
                </ol>
            @endif
        @endif
    </section>
@endunless

<section class="budget-section" aria-labelledby="justificationsTitre">
    <header class="budget-tete">
        <div>
            <h2 id="justificationsTitre">Examen des justifications par la DGF</h2>
            <p>Activités {{ $annee }} transmises : délai entre la transmission et la validation, renvois pour correction, dossiers en attente.</p>
        </div>
    </header>
    @if ($j['transmises'] === 0)
        <div class="dash-empty"><i class="bi bi-hourglass-split" aria-hidden="true"></i>Aucune justification {{ $annee }} transmise pour l’instant.</div>
    @else
        <dl class="budget-chiffres is-ligne">
            <div><dt>Délai moyen de validation</dt><dd>{{ AnalyseCircuit::duree($j['delai_moyen']) }}</dd><small>{{ $j['validees'] }} validées · plus long : {{ AnalyseCircuit::duree($j['delai_max']) }}</small></div>
            <div><dt>Renvoyées au moins une fois</dt><dd>{{ AnalyseBudgetaire::pct($j['part_renvoyees']) }}</dd><small>{{ $j['renvoyees'] }} sur {{ $j['transmises'] }} · {{ $j['plusieurs_renvois'] }} plusieurs fois</small></div>
            <div><dt>En attente d’examen</dt><dd>{{ $j['en_attente'] }}</dd><small>{{ $j['attente_moyenne'] !== null ? 'depuis '.AnalyseCircuit::duree($j['attente_moyenne']).' en moyenne' : 'aucune' }}</small></div>
        </dl>
    @endif
</section>

@unless ($seulementDgf)
    <section class="budget-section" aria-labelledby="depotsTitre">
        <header class="budget-tete">
            <div>
                <h2 id="depotsTitre">Dépôts de dernière minute</h2>
                <p>Premières transmissions des programmes {{ $annee }}, jour par jour pendant leur session de dépôt.</p>
            </div>
        </header>
        @if (! $circuit['depots'])
            <div class="dash-empty"><i class="bi bi-calendar-event" aria-hidden="true"></i>Pas encore de programme {{ $annee }} transmis pendant une session de dépôt.</div>
        @else
            <div class="depots-grille">
                @foreach ($circuit['depots'] as $d)
                    @php $max = max(1, (int) $d['jours']->max()); @endphp
                    <div class="depots-carte">
                        <h3>{{ $d['libelle'] }}</h3>
                        <p class="depots-resume"><b>{{ AnalyseBudgetaire::pct($d['part_dernier_jour']) }}</b> le dernier jour · <b>{{ AnalyseBudgetaire::pct($d['part_trois_derniers']) }}</b> les trois derniers jours</p>
                        <ol class="depots-jours" aria-label="Transmissions par jour, du {{ $d['session']->ouvre_le->format('d/m') }} au {{ $d['session']->ferme_le->format('d/m') }}">
                            @foreach ($d['jours'] as $jour => $n)
                                <li @class(['is-fin' => $loop->remaining < 3]) title="{{ \Illuminate\Support\Carbon::parse($jour)->format('d/m/Y') }} : {{ $n }}"><span data-hauteur="{{ $n ? max(6, round($n / $max * 100)) : 0 }}"></span></li>
                            @endforeach
                        </ol>
                        <p class="depots-axe"><span>{{ $d['session']->ouvre_le->format('d/m') }}</span><span>{{ $d['session']->ferme_le->format('d/m') }}</span></p>
                        <p class="budget-note">{{ $d['nombre'] }} {{ $d['nombre'] > 1 ? 'programmes transmis' : 'programme transmis' }}{{ $d['apres'] ? ', dont '.$d['apres'].' après la clôture (ouverture exceptionnelle)' : '' }}.</p>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@endunless
