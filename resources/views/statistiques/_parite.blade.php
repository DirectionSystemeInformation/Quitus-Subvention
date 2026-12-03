{{-- Onglet « Parité et classement » : part des femmes (fiches de renseignement, quatre années) et mouvements
     de catégorie d'une campagne à la précédente. $parite : AnalyseParite::pour() ; $mouvements : MouvementsCategorie::pour(). --}}
@use('App\Support\AnalyseBudgetaire')
@php
    $derniere = $parite['derniere'];
    $ecart = fn (?float $maintenant, ?float $avant) => $maintenant !== null && $avant !== null
        ? (($d = (int) round($maintenant - $avant)) === 0 ? 'stable par rapport à '.($derniere - 1) : ($d > 0 ? '+' : '−').abs($d).' point'.(abs($d) > 1 ? 's' : '').' par rapport à '.($derniere - 1))
        : null;
    $sens = [
        'montee' => ['Monte de catégorie', 'is-hausse'], 'progres' => ['Progresse dans sa catégorie', 'is-hausse'],
        'descente' => ['Descend de catégorie', 'is-baisse'], 'recul' => ['Recule dans sa catégorie', 'is-baisse'],
        'stable' => ['Même catégorie', ''], 'entree' => ['Entre dans le classement', ''], 'sortie' => ['Sort du classement', 'is-baisse'],
    ];
@endphp

<section class="budget-section" aria-labelledby="pariteTitre">
    <header class="budget-tete">
        <div>
            <h2 id="pariteTitre">Parité</h2>
            <p>Part des femmes dans les médailles remportées, les cadres formés et les passages de grade, d’après les fiches de renseignement.</p>
        </div>
        @if ($derniere)<div class="budget-tete-actions"><span>Fiches {{ $derniere }} · {{ $parite['fiches'] }} {{ $parite['fiches'] > 1 ? 'reçues' : 'reçue' }}</span></div>@endif
    </header>

    @if (! $derniere)
        <div class="dash-empty"><i class="bi bi-gender-ambiguous" aria-hidden="true"></i>Aucune fiche de renseignement de {{ $parite['annees'][0] }} à {{ end($parite['annees']) }} ne déclare de médailles, de cadres formés ou de passages de grade par sexe.</div>
    @else
        <div class="parite-cartes">
            @foreach (\App\Support\AnalyseParite::INDICATEURS as $cle => $indicateur)
                @php
                    $actuel = $parite['serie'][$derniere][$cle];
                    $max = max(1.0, (float) collect($parite['serie'])->max(fn ($p) => $p[$cle]['part'] ?? 0));
                @endphp
                <div class="parite-carte">
                    <h3>{{ $indicateur['libelle'] }}</h3>
                    <p class="parite-valeur">{{ AnalyseBudgetaire::pct($actuel['part']) }}</p>
                    <p class="parite-detail">
                        @if ($actuel['total'] > 0){{ $actuel['femmes'] }} sur {{ $actuel['total'] }} {{ $indicateur['unite'][$actuel['total'] > 1 ? 1 : 0] }} en {{ $derniere }}@else Non déclaré en {{ $derniere }}@endif
                        @if ($texte = $ecart($actuel['part'], $parite['precedente'][$cle]['part'] ?? null))<br><span>{{ $texte }}</span>@endif
                    </p>
                    <ol class="parite-serie" aria-label="Évolution sur quatre ans">
                        @foreach ($parite['serie'] as $an => $parts)
                            <li @class(['is-vide' => $parts[$cle]['part'] === null])>
                                <span class="parite-colonne" aria-hidden="true"><span style="height: {{ $parts[$cle]['part'] !== null ? max(3, round($parts[$cle]['part'] / $max * 100)) : 0 }}%"></span></span>
                                <b>{{ $parts[$cle]['part'] !== null ? AnalyseBudgetaire::pct($parts[$cle]['part']) : '-' }}</b>
                                <small>{{ $an }}</small>
                            </li>
                        @endforeach
                    </ol>
                </div>
            @endforeach
        </div>

        @if ($parite['federations']->isNotEmpty())
            <h3 class="budget-sous-titre">Par fédération en {{ $derniere }}</h3>
            <div class="table-responsive">
                <table class="market-table stats-table budget-table" data-pagination="10">
                    <caption class="sr-only">Part des femmes par fédération en {{ $derniere }}</caption>
                    <thead><tr><th scope="col">Fédération</th><th scope="col" class="is-amount">Médailles</th><th scope="col" class="is-amount">Cadres formés</th><th scope="col" class="is-amount">Passages de grade</th></tr></thead>
                    <tbody>
                        @foreach ($parite['federations'] as $l)
                            <tr>
                                <td title="{{ $l['federation']->federation_name }}">{{ $l['nom'] }}</td>
                                @foreach (['medailles', 'formations', 'grades'] as $cle)
                                    <td class="is-amount">@if ($l[$cle]['total'] > 0){{ AnalyseBudgetaire::pct($l[$cle]['part']) }} <small class="stats-sous-inline">{{ $l[$cle]['femmes'] }} / {{ $l[$cle]['total'] }}</small>@else - @endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="budget-note">Médailles : détail par sexe de la fiche (une médaille d’équipe peut compter plusieurs athlètes selon la saisie de la fédération). Seules les fiches transmises ou validées comptent.</p>
    @endif
</section>

<section class="budget-section" aria-labelledby="mouvementsTitre">
    <header class="budget-tete">
        <div>
            <h2 id="mouvementsTitre">Mouvements de catégorie</h2>
            <p>Les fédérations qui changent de catégorie d’une campagne à l’autre : A est la meilleure, puis B, C et D ; dans une catégorie, 1 est le meilleur rang.</p>
        </div>
        @if ($mouvements['etat'] === 'pret')<div class="budget-tete-actions"><span>Campagne {{ $mouvements['precedente']->annee_n1 }} → {{ $mouvements['courante']->annee_n1 }}</span></div>@endif
    </header>

    @if ($mouvements['etat'] === 'non_notee')
        <div class="dash-empty"><i class="bi bi-arrow-down-up" aria-hidden="true"></i>{{ $mouvements['courante'] ? 'Les catégories '.$annee.' seront connues une fois la pondération validée (étape 5).' : 'Aucune campagne '.$annee.'.' }}</div>
    @elseif ($mouvements['etat'] === 'sans_precedente')
        <div class="dash-empty"><i class="bi bi-arrow-down-up" aria-hidden="true"></i>Première campagne notée sur la plateforme : pas de comparaison possible.</div>
    @else
        @php $c = $mouvements['comptes']; @endphp
        <dl class="budget-chiffres is-ligne mouvements-chiffres">
            <div class="is-hausse"><dt>Montent de catégorie</dt><dd>{{ $c['montee'] }}</dd><small>et {{ $c['progres'] }} {{ $c['progres'] > 1 ? 'progressent dans leur catégorie' : 'progresse dans sa catégorie' }}</small></div>
            <div class="is-baisse"><dt>Descendent de catégorie</dt><dd>{{ $c['descente'] }}</dd><small>et {{ $c['recul'] }} {{ $c['recul'] > 1 ? 'reculent dans leur catégorie' : 'recule dans sa catégorie' }}</small></div>
            <div><dt>Même rang</dt><dd>{{ $c['stable'] }}</dd><small>catégorie et rang inchangés</small></div>
            <div><dt>Entrées et sorties</dt><dd>{{ $c['entree'] }} / {{ $c['sortie'] }}</dd><small>entrent dans le classement / en sortent</small></div>
        </dl>

        <div class="mouvements-grille">
            <div class="table-responsive">
                <table class="market-table stats-table mouvements-matrice" data-pagination="non" data-no-cartes>
                    <caption>Passages d’une catégorie à l’autre : en ligne la catégorie {{ $mouvements['precedente']->annee_n1 }}, en colonne la catégorie {{ $mouvements['courante']->annee_n1 }} ; « Hors » : hors classement.</caption>
                    <thead>
                        <tr><th scope="col">{{ $mouvements['precedente']->annee_n1 }} \ {{ $mouvements['courante']->annee_n1 }}</th>@foreach ([...\App\Support\MouvementsCategorie::LETTRES, '-'] as $vers)<th scope="col" class="is-amount">{{ $vers === '-' ? 'Hors' : $vers }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                        @foreach ($mouvements['matrice'] as $de => $ligne)
                            <tr>
                                <th scope="row">{{ $de === '-' ? 'Hors' : $de }}</th>
                                @foreach ($ligne as $vers => $nombre)
                                    @php
                                        $ordre = fn ($l) => $l === '-' ? 9 : array_search($l, \App\Support\MouvementsCategorie::LETTRES, true);
                                        $classe = $de === $vers ? 'is-diagonale' : ($de === '-' || $vers === '-' ? '' : ($ordre($vers) < $ordre($de) ? 'is-hausse' : 'is-baisse'));
                                    @endphp
                                    <td @class(['is-amount', $classe, 'is-zero' => ! $nombre])>{{ $nombre ?: '·' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mouvements-listes">
                @foreach (['montee' => 'Montées de catégorie', 'descente' => 'Descentes de catégorie'] as $cle => $titre)
                    <div class="budget-liste">
                        <h3>{{ $titre }}</h3>
                        @php $liste = $mouvements['lignes']->where('sens', $cle); @endphp
                        @if ($liste->isEmpty())
                            <p>Aucune.</p>
                        @else
                            <ul class="mouvements-liste">
                                @foreach ($liste as $l)<li><span title="{{ $l['federation']->federation_name }}">{{ $l['nom'] }}</span><b>{{ $l['avant'] }} → {{ $l['maintenant'] }}</b><small>{{ \App\Support\EvolutionFederation::nb($l['score_avant']) }} → {{ \App\Support\EvolutionFederation::nb($l['score']) }} points</small></li>@endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <details class="mouvements-detail">
            <summary>Toutes les fédérations ({{ $mouvements['lignes']->count() }})</summary>
            <div class="table-responsive">
                <table class="market-table stats-table budget-table" data-pagination="10">
                    <thead><tr><th scope="col">Fédération</th><th scope="col">{{ $mouvements['precedente']->annee_n1 }}</th><th scope="col">{{ $mouvements['courante']->annee_n1 }}</th><th scope="col">Évolution</th></tr></thead>
                    <tbody>
                        @foreach ($mouvements['lignes'] as $l)
                            <tr>
                                <td title="{{ $l['federation']->federation_name }}">{{ $l['nom'] }}</td>
                                <td>{{ $l['avant'] ?? '-' }}@if ($l['score_avant'] !== null) <small class="stats-sous-inline">{{ \App\Support\EvolutionFederation::nb($l['score_avant']) }} pts</small>@endif</td>
                                <td>{{ $l['maintenant'] ?? '-' }}@if ($l['score'] !== null) <small class="stats-sous-inline">{{ \App\Support\EvolutionFederation::nb($l['score']) }} pts</small>@endif</td>
                                <td><span @class(['mouvements-sens', $sens[$l['sens']][1]])>{{ $sens[$l['sens']][0] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</section>
