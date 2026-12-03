{{-- Onglet « Activités par axe » : du prévu (programmes réaménagés) au réalisé (activités validées par la DGF),
     par axe et sous-axe, puis par portée (national, international, cadre d'évolution). $activites : AnalyseActivites::pour(). --}}
@use('App\Support\AnalyseBudgetaire')
@use('App\Support\TableauDeBord')
@php
    $court = fn (?float $v) => AnalyseBudgetaire::court($v);
    $total = $activites['total'];
    $fiches = $activites['fiches'];
@endphp

<section class="budget-section" aria-labelledby="axesTitre">
    <header class="budget-tete">
        <div>
            <h2 id="axesTitre">Du prévu au réalisé, par axe</h2>
            <p>Prévu : activités des programmes réaménagés {{ $annee }} validés. Réalisé : activités {{ $annee }} justifiées et validées par la DGF.</p>
        </div>
        <div class="budget-tete-actions"><span>{{ $activites['programmes'] }} {{ $activites['programmes'] > 1 ? 'programmes réaménagés' : 'programme réaménagé' }} · {{ $total['prevues'] }} activités prévues</span></div>
    </header>

    @if ($activites['axes']->isEmpty())
        <div class="dash-empty"><i class="bi bi-diagram-3" aria-hidden="true"></i>Aucun programme réaménagé {{ $annee }} validé ni activité {{ $annee }} validée pour ces critères.</div>
    @else
        <dl class="budget-chiffres is-ligne">
            <div><dt>Prévu</dt><dd>{{ TableauDeBord::fcfaCourt($total['prevu']) }}</dd><small>{{ $total['prevues'] }} activités au programme</small></div>
            <div><dt>Réalisé et validé</dt><dd>{{ TableauDeBord::fcfaCourt($total['realise']) }}</dd><small>{{ $total['realisees'] }} activités justifiées</small></div>
            <div><dt>Taux de réalisation</dt><dd>{{ AnalyseBudgetaire::pct($total['taux']) }}</dd><small>réalisé / prévu, en montant</small></div>
        </dl>

        <div class="table-responsive budget-tableau">
            <table class="market-table stats-table axes-table" data-pagination="non">
                <caption class="sr-only">Prévu et réalisé par axe et sous-axe, exercice {{ $annee }}</caption>
                <thead>
                    <tr><th scope="col">Axe et sous-axe</th><th scope="col" class="is-amount">Prévu</th><th scope="col" class="is-amount">Activités prévues</th><th scope="col" class="is-amount">Réalisé</th><th scope="col" class="is-amount">Activités réalisées</th><th scope="col" class="is-amount">Taux</th></tr>
                </thead>
                @foreach ($activites['axes'] as $axe)
                    <tbody>
                        <tr class="axes-axe">
                            <th scope="rowgroup">{{ $axe['libelle'] }}</th>
                            <td class="is-amount">{{ $court($axe['prevu']) }}</td><td class="is-amount">{{ $axe['prevues'] }}</td>
                            <td class="is-amount">{{ $court($axe['realise']) }}</td><td class="is-amount">{{ $axe['realisees'] }}</td>
                            <td class="is-amount">{{ AnalyseBudgetaire::pct($axe['taux']) }}</td>
                        </tr>
                        @foreach ($axe['sous_axes'] as $s)
                            <tr>
                                <td class="axes-sous-axe">@if ($s['code'])<span>{{ $s['code'] }}</span>@endif {{ $s['libelle'] }}</td>
                                <td class="is-amount">{{ $court($s['prevu']) }}</td><td class="is-amount">{{ $s['prevues'] }}</td>
                                <td class="is-amount">{{ $court($s['realise']) }}</td><td class="is-amount">{{ $s['realisees'] }}</td>
                                <td class="is-amount budget-part">
                                    {{ AnalyseBudgetaire::pct($s['taux']) }}
                                    @if ($s['taux'] !== null)<span class="budget-mini" aria-hidden="true"><span @class(['is-bas' => $s['taux'] < 70]) style="width: {{ min(100, round($s['taux'])) }}%"></span></span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
        <p class="budget-note">Montants en FCFA. Seules comptent les fédérations dont le programme réaménagé {{ $annee }} est validé ; une activité validée hors programme compte dans son sous-axe, sans prévu en face. Le taux d’un exercice en cours monte au fil des justifications.</p>
    @endif
</section>

<section class="budget-section" aria-labelledby="porteeTitre">
    <header class="budget-tete">
        <div>
            <h2 id="porteeTitre">National et international</h2>
            <p>Les montants selon la portée des sous-axes du canevas, puis les activités nationales et internationales déclarées dans les fiches de renseignement {{ $annee }}.</p>
        </div>
    </header>
    <div class="portee-cartes">
        @foreach ($activites['portees'] as $cle => $p)
            <div @class(['portee-carte', 'is-'.$cle])>
                <h3>{{ $p['libelle'] }}</h3>
                <p class="portee-valeur">{{ TableauDeBord::fcfaCourt($p['realise']) }} <small>sur {{ TableauDeBord::fcfaCourt($p['prevu']) }} prévus</small></p>
                <span class="budget-barre" aria-hidden="true"><span style="width: {{ $p['taux'] !== null ? min(100, max(1.5, round($p['taux'], 1))) : 0 }}%"></span></span>
                <p class="portee-detail">{{ AnalyseBudgetaire::pct($p['taux']) }} réalisé · {{ $p['realisees'] }} / {{ $p['prevues'] }} activités</p>
            </div>
        @endforeach
    </div>

    <h3 class="budget-sous-titre">Activités déclarées dans les fiches de renseignement {{ $annee }}</h3>
    @if ($fiches['nombre'] === 0)
        <p class="budget-note">Aucune fiche de renseignement {{ $annee }} transmise pour l’instant : elles arrivent avec la campagne {{ $annee + 1 }}.</p>
    @else
        <dl class="budget-chiffres is-ligne">
            <div><dt>Activités nationales</dt><dd>{{ AnalyseBudgetaire::pct($fiches['national']['taux']) }}</dd><small>{{ $fiches['national']['realisees'] }} réalisées sur {{ $fiches['national']['programmees'] }} programmées</small></div>
            <div><dt>Activités internationales</dt><dd>{{ AnalyseBudgetaire::pct($fiches['international']['taux']) }}</dd><small>{{ $fiches['international']['realisees'] }} réalisées sur {{ $fiches['international']['programmees'] }} programmées</small></div>
            <div><dt>Hors programme</dt><dd>{{ $fiches['hors_programme'] }}</dd><small>activités réalisées sans être programmées</small></div>
        </dl>
        <p class="budget-note">{{ $fiches['nombre'] }} {{ $fiches['nombre'] > 1 ? 'fiches transmises ou validées' : 'fiche transmise ou validée' }}. Les fiches comptent des activités, pas des montants.</p>
    @endif
</section>
