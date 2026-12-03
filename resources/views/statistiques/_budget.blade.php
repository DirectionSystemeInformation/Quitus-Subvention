{{-- Onglet « Budget et efficience » (statistiques DSHN et nationales) : du demandé au justifié, puis efficience
     (subvention et médailles de l'année financée). $budget : AnalyseBudgetaire::pour() ; $lienBilan : bilan PDF ou null. --}}
@use('App\Support\AnalyseBudgetaire')
@use('App\Support\TableauDeBord')
@php
    $t = $budget['totaux'];
    $indicateurs = $budget['indicateurs'];
    $efficience = $budget['efficience'];
    $ecart = $indicateurs['ecart_arbitrage'];
    $court = fn (?float $v) => AnalyseBudgetaire::court($v);
    $cout = fn (?float $v) => $v !== null ? TableauDeBord::fcfaCourt($v) : '-';
    $seuil = \App\Support\FederationsASuivre::seuils()['suivi_part_justifiee'];
@endphp

@if (! $budget['campagne'])
    <div class="dash-empty"><i class="bi bi-cash-coin" aria-hidden="true"></i>Aucune campagne {{ $annee }} : choisissez un autre exercice.</div>
@elseif ($budget['lignes']->isEmpty())
    <div class="dash-empty"><i class="bi bi-cash-coin" aria-hidden="true"></i>Aucune fédération retenue dans la campagne {{ $annee }} pour ces critères.</div>
@else
    <section class="budget-section" aria-labelledby="budgetFluxTitre">
        <header class="budget-tete">
            <div>
                <h2 id="budgetFluxTitre">Demandé, accordé, justifié</h2>
                <p>Du montant demandé dans les programmes budgétisés {{ $annee }} à ce que la DGF a validé comme justifié.</p>
            </div>
            <div class="budget-tete-actions">
                <span>Campagne {{ $annee }} · {{ $t['federations'] }} {{ $t['federations'] > 1 ? 'fédérations retenues' : 'fédération retenue' }}</span>
                @if ($lienBilan)<a href="{{ $lienBilan }}" class="btn btn-sm"><x-ui-icon name="file" /> Bilan de la campagne (PDF)</a>@endif
            </div>
        </header>

        <div class="budget-flux">
            <div>
                <ol class="budget-entonnoir">
                    @foreach ($budget['etapes'] as $etape)
                        <li @class(['budget-etape', 'is-'.$etape['cle'], 'is-vide' => $etape['montant'] === null])>
                            <span class="budget-etape-libelle">{{ $etape['libelle'] }}<small>{{ $etape['source'] }}</small></span>
                            <span class="budget-barre" aria-hidden="true">@if ($etape['montant'] !== null)<span style="width: {{ max(1.5, round($etape['largeur'], 1)) }}%"></span>@endif</span>
                            <span class="budget-etape-part">{{ $etape['part'] !== null ? AnalyseBudgetaire::pct($etape['part']) : '' }}</span>
                            <strong class="budget-etape-montant">{{ $etape['montant'] !== null ? TableauDeBord::fcfaCourt($etape['montant']) : $etape['attente'] }}</strong>
                        </li>
                    @endforeach
                </ol>
                @if ($t['avec_demande'] < $t['federations'])
                    <p class="budget-note">Demandé connu pour {{ $t['avec_demande'] }} {{ $t['avec_demande'] > 1 ? 'fédérations' : 'fédération' }} sur {{ $t['federations'] }} : les autres n’ont pas transmis de programme budgétisé {{ $annee }} sur la plateforme. La couverture ne porte que sur les premières.</p>
                @endif
            </div>
            <dl class="budget-chiffres">
                <div><dt>Demande couverte</dt><dd>{{ AnalyseBudgetaire::pct($indicateurs['couverture']) }}</dd><small>final / demandé</small></div>
                <div><dt>Écart d’arbitrage</dt><dd>{{ $ecart === null ? '-' : (abs($ecart) < 0.5 ? '0 %' : ($ecart > 0 ? '+' : '−').number_format(abs($ecart), 0, ',', ' ').' %') }}</dd><small>arbitré / proposé</small></div>
                <div><dt>Subvention justifiée</dt><dd>{{ AnalyseBudgetaire::pct($indicateurs['part_justifiee']) }}</dd><small>justifié / final</small></div>
            </dl>
        </div>
        <div class="table-responsive budget-tableau">
            <table class="market-table stats-table budget-table" data-pagination="10">
                <caption class="sr-only">Demandé, final et justifié par fédération, campagne {{ $annee }}</caption>
                <thead>
                    <tr><th scope="col">Fédération</th><th scope="col" class="is-amount">Demandé</th><th scope="col" class="is-amount">Final</th><th scope="col" class="is-amount">Couverture</th><th scope="col" class="is-amount">Justifié</th><th scope="col" class="is-amount">Part justifiée</th></tr>
                </thead>
                <tbody>
                    @foreach ($budget['lignes'] as $l)
                        <tr>
                            <td title="{{ $l['federation']->federation_name }}">{{ $l['nom'] }}</td>
                            <td class="is-amount">{{ $court($l['demande']) }}</td>
                            <td class="is-amount">{{ $court($l['final']) }}</td>
                            <td class="is-amount">{{ AnalyseBudgetaire::pct($l['couverture']) }}</td>
                            <td class="is-amount">{{ $l['final'] !== null ? $court($l['justifie']) : '-' }}</td>
                            <td class="is-amount budget-part">
                                {{ AnalyseBudgetaire::pct($l['part_justifiee']) }}
                                @if ($l['part_justifiee'] !== null)<span class="budget-mini" aria-hidden="true"><span @class(['is-bas' => $l['part_justifiee'] < $seuil]) style="width: {{ min(100, round($l['part_justifiee'])) }}%"></span></span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                @if ($budget['lignes']->count() > 1)
                    <tfoot>
                        <tr><td>Total</td><td class="is-amount">{{ $court($t['demande']) }}</td><td class="is-amount">{{ $court($t['final']) }}</td><td class="is-amount">{{ AnalyseBudgetaire::pct($indicateurs['couverture']) }}</td><td class="is-amount">{{ $court($t['justifie']) }}</td><td class="is-amount">{{ AnalyseBudgetaire::pct($indicateurs['part_justifiee']) }}</td></tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <p class="budget-note">Montants en FCFA. Demandé : activités des programmes budgétisés transmis, déduction faite de la contribution des partenaires. Justifié : activités {{ $annee }} validées par la DGF.</p>

        @if (count($budget['categories']) > 1)
            <h3 class="budget-sous-titre">Par catégorie</h3>
            <div class="table-responsive">
                <table class="market-table stats-table budget-table" data-pagination="non">
                    <caption class="sr-only">Demandé, final et justifié par catégorie, campagne {{ $annee }}</caption>
                    <thead>
                        <tr><th scope="col">Catégorie</th><th scope="col" class="is-amount">Fédérations</th><th scope="col" class="is-amount">Demandé</th><th scope="col" class="is-amount">Final</th><th scope="col" class="is-amount">Couverture</th><th scope="col" class="is-amount">Justifié</th><th scope="col" class="is-amount">Part justifiée</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($budget['categories'] as $c)
                            <tr>
                                <td>{{ $c['libelle'] }}</td>
                                <td class="is-amount">{{ $c['federations'] }}</td>
                                <td class="is-amount">{{ $court($c['demande']) }}</td>
                                <td class="is-amount">{{ $court($c['final']) }}</td>
                                <td class="is-amount">{{ AnalyseBudgetaire::pct($c['couverture']) }}</td>
                                <td class="is-amount">{{ $c['final'] !== null ? $court($c['justifie']) : '-' }}</td>
                                <td class="is-amount">{{ AnalyseBudgetaire::pct($c['part_justifiee']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @php $concentration = $budget['concentration']; @endphp
    @if ($concentration['nombre'] > 1)
        <section class="budget-section" aria-labelledby="budgetConcentrationTitre">
            <header class="budget-tete">
                <div>
                    <h2 id="budgetConcentrationTitre">Concentration de l’enveloppe</h2>
                    <p>Comment la subvention finale se partage : la part des cinq fédérations les mieux dotées et l’écart entre la plus grosse et la plus petite subvention.</p>
                </div>
                <div class="budget-tete-actions"><span>{{ $concentration['nombre'] }} fédérations financées · {{ TableauDeBord::fcfaCourt($concentration['total']) }}</span></div>
            </header>
            <div class="budget-empile" role="img" aria-label="Part de chacune des cinq premières fédérations dans l’enveloppe">
                @foreach ($concentration['premieres'] as $i => $p)<span class="is-rang-{{ $i }}" style="width: {{ round($p['part'], 2) }}%" title="{{ $p['nom'] }} : {{ AnalyseBudgetaire::pct($p['part']) }}"></span>@endforeach
                @if ($concentration['nombre'] > 5)<span class="is-reste" style="width: {{ round(100 - $concentration['part_premieres'], 2) }}%"></span>@endif
            </div>
            <ol class="budget-empile-legende">
                @foreach ($concentration['premieres'] as $i => $p)<li><i class="is-rang-{{ $i }}" aria-hidden="true"></i>{{ $p['nom'] }} <b>{{ AnalyseBudgetaire::pct($p['part']) }}</b></li>@endforeach
                @if ($concentration['nombre'] > 5)<li><i class="is-reste" aria-hidden="true"></i>{{ $concentration['nombre'] - 5 }} autres <b>{{ AnalyseBudgetaire::pct(100 - $concentration['part_premieres']) }}</b></li>@endif
            </ol>
            <dl class="budget-chiffres is-ligne">
                @if ($concentration['nombre'] > 5)
                    <div><dt>Part des 5 premières</dt><dd>{{ AnalyseBudgetaire::pct($concentration['part_premieres']) }}</dd>
                        <small>{{ $concentration['part_premieres_avant'] !== null ? AnalyseBudgetaire::pct($concentration['part_premieres_avant']).' en '.$concentration['annee_avant'] : 'de l’enveloppe' }}</small></div>
                @endif
                <div><dt>Plus grosse / plus petite</dt><dd>{{ $concentration['rapport'] !== null ? '× '.\App\Support\EvolutionFederation::nb($concentration['rapport']) : '-' }}</dd>
                    <small>{{ $concentration['plus_grosse']['nom'] }} {{ TableauDeBord::fcfaCourt($concentration['plus_grosse']['final']) }} · {{ $concentration['plus_petite']['nom'] }} {{ TableauDeBord::fcfaCourt($concentration['plus_petite']['final']) }}</small></div>
                <div><dt>Subvention médiane</dt><dd>{{ TableauDeBord::fcfaCourt($concentration['mediane']) }}</dd><small>la moitié des fédérations reçoit moins</small></div>
            </dl>
        </section>
    @endif

    <section class="budget-section" aria-labelledby="budgetEfficienceTitre">
        <header class="budget-tete">
            <div>
                <h2 id="budgetEfficienceTitre">Efficience : subvention et médailles</h2>
                <p>Chaque point est une fédération. La ligne en tirets marque le coût moyen national d’un point-médaille : au-dessus, la fédération obtient plus de médailles que la moyenne pour la même subvention.</p>
            </div>
            <div class="budget-tete-actions"><span>Subvention {{ $annee }} · médailles obtenues en {{ $annee }}</span></div>
        </header>

        @if ($efficience['points']->isEmpty())
            <div class="dash-empty"><i class="bi bi-trophy" aria-hidden="true"></i>
                {{ $t['financees'] ? 'Les médailles '.$annee.' seront connues avec les fiches de renseignement '.$annee.', transmises pour la campagne '.($annee + 1).'.' : 'Aucune subvention finale pour l’instant : l’efficience se calcule après la validation du Ministre.' }}
            </div>
        @else
            <div class="budget-grille">
                <figure class="budget-nuage">
                    {!! $efficience['nuage'] !!}
                    <figcaption class="budget-legende">
                        <span><i style="background: {{ AnalyseBudgetaire::VERT }}"></i>Moins cher que la moyenne</span>
                        <span><i style="background: {{ AnalyseBudgetaire::ORANGE }}"></i>Plus cher que la moyenne ou sans médaille</span>
                        @if ($efficience['moyenne'])<span><i class="is-trait"></i>Moyenne nationale : {{ TableauDeBord::fcfaCourt($efficience['moyenne']) }} par point-médaille</span>@endif
                    </figcaption>
                </figure>
                <div class="budget-listes">
                    @if ($efficience['plus_bas']->isNotEmpty())
                        <div class="budget-liste">
                            <h3>Coût par point-médaille le plus bas</h3>
                            <ol>@foreach ($efficience['plus_bas'] as $l)<li><span>{{ $l['nom'] }}</span><b>{{ $cout($l['cout_point']) }}</b></li>@endforeach</ol>
                        </div>
                        <div class="budget-liste">
                            <h3>Coût par point-médaille le plus élevé</h3>
                            <ol>@foreach ($efficience['plus_eleves'] as $l)<li><span>{{ $l['nom'] }}</span><b>{{ $cout($l['cout_point']) }}</b></li>@endforeach</ol>
                        </div>
                    @endif
                    @if ($efficience['sans_medaille']->isNotEmpty())
                        <div class="budget-liste">
                            <h3>Financées sans médaille déclarée</h3>
                            <p>{{ $efficience['sans_medaille']->pluck('nom')->implode(', ') }}</p>
                        </div>
                    @endif
                    <div class="budget-liste">
                        <h3>Cofinancement</h3>
                        @if ($budget['cofinancement']['part'] !== null)
                            <p>{{ AnalyseBudgetaire::pct($budget['cofinancement']['part']) }} des ressources déclarées viennent des partenaires et des fonds propres (fiches {{ $annee }})@if ($budget['cofinancement']['avant'] !== null), contre {{ AnalyseBudgetaire::pct($budget['cofinancement']['avant']) }} en {{ $annee - 1 }}@endif.</p>
                        @else
                            <p>Aucune ressource déclarée dans les fiches {{ $annee }}.</p>
                        @endif
                    </div>
                </div>
            </div>
            <p class="budget-note">
                Médailles : fiches de renseignement {{ $annee }} ({{ $budget['fiches']['recues'] }} reçue{{ $budget['fiches']['recues'] > 1 ? 's' : '' }} sur {{ $budget['fiches']['attendues'] }} fédération{{ $budget['fiches']['attendues'] > 1 ? 's' : '' }} financée{{ $budget['fiches']['attendues'] > 1 ? 's' : '' }}), transmises pour la campagne {{ $annee + 1 }}.
                Points-médailles : zonale 1, continentale 2, internationale 3, mondiale 4. Les disciplines n’ont pas toutes le même calendrier de compétitions : c’est un repère, pas un classement.
            </p>
        @endif
    </section>

    @php $athletes = $budget['athletes']; @endphp
    <section class="budget-section" aria-labelledby="budgetAthletesTitre">
        <header class="budget-tete">
            <div>
                <h2 id="budgetAthletesTitre">Athlètes suivis et subvention</h2>
                <p>Athlètes dont le profil est validé dans le portail Suivi des talents, rattachés à leur fédération, et subvention finale {{ $annee }} par athlète.</p>
            </div>
        </header>
        @if ($athletes['total'] === 0)
            <div class="dash-empty"><i class="bi bi-person-badge" aria-hidden="true"></i>Aucun athlète validé dans le portail Suivi des talents pour ces fédérations.</div>
        @else
            <dl class="budget-chiffres is-ligne">
                <div><dt>Athlètes suivis</dt><dd>{{ $athletes['total'] }}</dd><small>dont {{ $athletes['haut_potentiel'] }} à haut potentiel</small></div>
                <div><dt>Fédérations concernées</dt><dd>{{ $athletes['federations'] }} / {{ $athletes['lignes']->count() }}</dd><small>ont au moins un athlète validé</small></div>
                <div><dt>Subvention par athlète</dt><dd>{{ $cout($athletes['par_athlete']) }}</dd><small>fédérations financées ayant des athlètes</small></div>
            </dl>
            <div class="table-responsive budget-tableau">
                <table class="market-table stats-table budget-table" data-pagination="10">
                    <caption class="sr-only">Athlètes suivis et subvention par athlète, campagne {{ $annee }}</caption>
                    <thead>
                        <tr><th scope="col">Fédération</th><th scope="col" class="is-amount">Athlètes</th><th scope="col" class="is-amount">Haut potentiel</th><th scope="col" class="is-amount">Subvention finale</th><th scope="col" class="is-amount">Par athlète</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($athletes['lignes']->filter(fn ($a) => $a['athletes'] > 0) as $a)
                            <tr>
                                <td title="{{ $a['federation']->federation_name }}">{{ $a['nom'] }}</td>
                                <td class="is-amount">{{ $a['athletes'] }}</td>
                                <td class="is-amount">{{ $a['haut_potentiel'] }}</td>
                                <td class="is-amount">{{ $court($a['final']) }}</td>
                                <td class="is-amount">{{ $cout($a['par_athlete']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="budget-note">Le portail Suivi des talents se remplit au fil des saisies des fédérations : un effectif bas peut traduire un profil pas encore saisi ou validé.</p>
        @endif
    </section>
@endif
