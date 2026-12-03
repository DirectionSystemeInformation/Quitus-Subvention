{{-- Bilan national d'une campagne (deux pages A4) : données de BilanCampagne::donnees(). Même en-tête et mêmes styles
     que le dossier complet d'une fédération ; uniquement des tableaux (dompdf ne gère ni grille ni flexbox). --}}
@use('App\Support\AnalyseBudgetaire')
@use('App\Support\TableauDeBord')
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Bilan de la campagne de subvention {{ $annee }}</title>
    <style>
        @page { margin: 1.2cm 1.3cm 1.5cm; }
        body { font-family: Helvetica, Arial, sans-serif; color: #111; font-size: 9.5pt; line-height: 1.35; }
        table.entete { width: 100%; border-collapse: collapse; font-family: 'Times New Roman', Times, serif; }
        table.entete td { vertical-align: top; padding: 0; font-weight: bold; font-size: 9.5pt; }
        .ministere { width: 58%; text-align: center; }
        .ministere .sep { font-weight: normal; letter-spacing: 1px; line-height: 1; margin: 1px 0 2px; }
        .etat { text-align: center; }
        .etat .devise { display: block; margin-top: 2px; font-size: 9pt; font-style: italic; }
        .ruban { height: 5px; margin: 10px 0 0; background: #ef2b2d; border-bottom: 5px solid #009e49; }
        .titre { margin: 16px 0 2px; text-align: center; font-size: 16pt; font-weight: bold; color: #00602f; }
        .sous-titre { margin: 0 0 4px; text-align: center; font-size: 11pt; font-weight: bold; text-transform: uppercase; }
        .meta { margin: 0 0 10px; text-align: center; font-size: 9pt; color: #444; }
        .provisoire { margin: 0 0 10px; padding: 6px 9px; border: 1px solid #e0b252; background: #fff6e5; color: #7a4d00; font-size: 9pt; }
        h1 { margin: 12px 0 7px; padding: 5px 9px; background: #00602f; color: #fff; font-size: 11.5pt; }
        p { margin: 0 0 6px; }
        .saut { page-break-before: always; }
        h1 { page-break-after: avoid; }
        .groupe { page-break-inside: avoid; }
        table.donnees tr, table.cles tr, table.barres tr { page-break-inside: avoid; }
        .note { color: #555; font-size: 8.5pt; }
        table.cles { width: 100%; border-collapse: separate; border-spacing: 5px; margin: -5px -5px 0; }
        table.cles td { width: 33.3%; padding: 7px 9px; border: 1px solid #cfdcd4; background: #f6faf7; vertical-align: top; }
        table.cles .libelle { display: block; color: #555; font-size: 8.5pt; }
        table.cles .valeur { display: block; margin: 2px 0 1px; color: #10231a; font-size: 14pt; font-weight: bold; }
        table.cles .precision { display: block; color: #00602f; font-size: 8.3pt; font-weight: bold; }
        ul.faits { margin: 0; padding-left: 16px; }
        ul.faits li { margin: 3px 0; }
        table.barres { width: 100%; border-collapse: collapse; }
        table.barres td { padding: 3px 0; vertical-align: middle; }
        table.barres .libelle { width: 22%; font-weight: bold; }
        table.barres .valeur { width: 24%; text-align: right; white-space: nowrap; }
        .barre { height: 11px; background: #007a3d; }
        table.donnees { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        table.donnees th, table.donnees td { border: 1px solid #bbb; padding: 3px 5px; vertical-align: top; font-size: 8.8pt; }
        table.donnees th { background: #eef4f0; text-align: left; font-weight: bold; }
        table.donnees .nombre { text-align: right; white-space: nowrap; }
        table.donnees .centre { text-align: center; }
        table.donnees tr.total td { background: #e6f0ea; font-weight: bold; }
        table.fixe { table-layout: fixed; }
        table.donnees.fixe th, table.donnees.fixe th.nombre { white-space: normal; }
        .vide { padding: 6px 9px; border: 1px dashed #999; color: #555; font-style: italic; }
        .pied { position: fixed; bottom: -1cm; left: 0; right: 0; font-size: 7.5pt; color: #555; border-top: 1px solid #ccc; padding-top: 3px; }
        .pied .droite { float: right; }
        .pied .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="pied">
        <span>Bilan de la campagne de subvention {{ $annee }} · édité le {{ now()->format('d/m/Y à H:i') }}{{ $auteur ? ' par '.$auteur->name : '' }}</span>
        <span class="droite">Plateforme Quitus · page <span class="page"></span></span>
    </div>

    <table class="entete">
        <tr>
            <td class="ministere">
                MINISTERE DES SPORTS,<br>DE LA JEUNESSE ET DE L’EMPLOI
                <div class="sep">------------------</div>
                SECRETARIAT GENERAL
                <div class="sep">------------------</div>
                DIRECTION GENERALE DES SPORTS<br>ET DES LOISIRS
                <div class="sep">------------------</div>
                DIRECTION DU SPORT DE HAUT NIVEAU
            </td>
            <td class="etat">BURKINA FASO<span class="devise">La Patrie ou la Mort, nous Vaincrons</span></td>
        </tr>
    </table>
    <div class="ruban"></div>

    <p class="titre">Bilan de la campagne de subvention {{ $annee }}</p>
    <p class="sous-titre">Synthèse nationale</p>
    <p class="meta">Rapports d’activité {{ $annee - 1 }} · Programmes d’activités {{ $annee }} · situation au {{ today()->format('d/m/Y') }}</p>
    @if ($provisoire)
        <p class="provisoire">La répartition n’est pas encore validée par le Ministre : les montants de ce bilan sont provisoires.</p>
    @endif

    <h1>1. Chiffres clés</h1>
    <table class="cles">
        @foreach (array_chunk($chiffres, 3) as $rangee)
            <tr>
                @foreach ($rangee as [$libelle, $valeur, $precision])
                    <td><span class="libelle">{{ $libelle }}</span><span class="valeur">{{ $valeur }}</span><span class="precision">{{ $precision }}</span></td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <h1>2. Faits marquants</h1>
    @if ($faits)
        <ul class="faits">@foreach ($faits as $fait)<li>{{ $fait }}</li>@endforeach</ul>
    @else
        <p class="vide">Pas encore assez de données pour dégager des faits marquants.</p>
    @endif

    <h1>3. Répartition par catégorie et concentration</h1>
    @if ($categories)
        <table class="barres">
            @foreach ($categories as $categorie)
                <tr>
                    <td class="libelle">{{ $categorie['libelle'] }}</td>
                    <td><div class="barre" style="width: {{ max(1, $categorie['largeur']) }}%;"></div></td>
                    <td class="valeur">{{ AnalyseBudgetaire::court($categorie['montant']) }} · {{ $categorie['nombre'] }} féd.</td>
                </tr>
            @endforeach
        </table>
        <p class="note">Subvention finale en FCFA et nombre de fédérations financées par catégorie.</p>
        @php $concentration = $analyse['concentration']; @endphp
        @if ($concentration['nombre'] > 1)
            <table class="cles">
                <tr>
                    @if ($concentration['nombre'] > 5)
                        <td><span class="libelle">Part des 5 fédérations les mieux dotées</span><span class="valeur">{{ AnalyseBudgetaire::pct($concentration['part_premieres']) }}</span>
                            <span class="precision">{{ $concentration['part_premieres_avant'] !== null ? AnalyseBudgetaire::pct($concentration['part_premieres_avant']).' en '.$concentration['annee_avant'] : 'de l’enveloppe' }}</span></td>
                    @endif
                    <td><span class="libelle">Plus grosse / plus petite subvention</span><span class="valeur">{{ $concentration['rapport'] !== null ? '× '.\App\Support\EvolutionFederation::nb($concentration['rapport']) : '-' }}</span>
                        <span class="precision">{{ $concentration['plus_grosse']['nom'] }} {{ AnalyseBudgetaire::court($concentration['plus_grosse']['final']) }} · {{ $concentration['plus_petite']['nom'] }} {{ AnalyseBudgetaire::court($concentration['plus_petite']['final']) }}</span></td>
                    <td><span class="libelle">Subvention médiane</span><span class="valeur">{{ TableauDeBord::fcfaCourt($concentration['mediane']) }}</span><span class="precision">la moitié des fédérations reçoit moins</span></td>
                </tr>
            </table>
        @endif
    @else
        <p class="vide">Aucune subvention finale pour l’instant.</p>
    @endif

    <div class="saut"></div>
    <h1 style="margin-top: 22px;">4. Déroulement de la campagne</h1>
    @if ($deroulement)
        <table class="donnees">
            <tr><th>Étape</th><th>Date ou période</th><th>Résultat</th></tr>
            @foreach ($deroulement as [$etape, $date, $resultat])
                <tr><td>{{ $etape }}</td><td>{{ $date }}</td><td>{{ $resultat }}</td></tr>
            @endforeach
        </table>
    @else
        <p class="vide">Aucune étape datée pour l’instant.</p>
    @endif

    <h1>5. Répartition et justification par fédération</h1>
    @if ($financees->isNotEmpty())
        <table class="donnees fixe">
            <tr><th style="width: 35%;">Fédération</th><th class="centre" style="width: 6%;">Cat.</th><th class="nombre" style="width: 12%;">Subvention finale</th><th class="nombre" style="width: 12%;">Justifié validé</th>
                <th class="nombre" style="width: 11%;">Part justifiée</th><th class="nombre" style="width: 12%;">Points-médailles</th><th class="nombre" style="width: 12%;">Coût par point</th></tr>
            @foreach ($financees as $l)
                <tr>
                    <td>{{ $l['federation']->federation_name }}</td>
                    <td class="centre">{{ $l['categorie'] ?? '-' }}</td>
                    <td class="nombre">{{ AnalyseBudgetaire::court($l['final']) }}</td>
                    <td class="nombre">{{ AnalyseBudgetaire::court($l['justifie']) }}</td>
                    <td class="nombre">{{ AnalyseBudgetaire::pct($l['part_justifiee']) }}</td>
                    <td class="nombre">{{ $l['points'] !== null ? \App\Support\EvolutionFederation::nb($l['points']) : '-' }}</td>
                    <td class="nombre">{{ $l['cout_point'] !== null ? AnalyseBudgetaire::court($l['cout_point']) : '-' }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td>Total</td><td></td>
                <td class="nombre">{{ AnalyseBudgetaire::court($analyse['totaux']['final']) }}</td>
                <td class="nombre">{{ AnalyseBudgetaire::court($analyse['totaux']['justifie']) }}</td>
                <td class="nombre">{{ AnalyseBudgetaire::pct($analyse['indicateurs']['part_justifiee']) }}</td>
                <td class="nombre">{{ $analyse['fiches']['recues'] ? \App\Support\EvolutionFederation::nb((float) $financees->sum('points')) : '-' }}</td>
                <td class="nombre">{{ $analyse['efficience']['moyenne'] ? AnalyseBudgetaire::court($analyse['efficience']['moyenne']) : '-' }}</td>
            </tr>
        </table>
        <p class="note">Montants en FCFA. Justifié validé : activités {{ $annee }} validées par la DGF{{ $clos ? '' : ' au '.today()->format('d/m/Y').' (exercice en cours)' }}.
            Points-médailles : zonale 1, continentale 2, internationale 3, mondiale 4 (fiches de renseignement {{ $annee }} : {{ $analyse['fiches']['recues'] }} reçue{{ $analyse['fiches']['recues'] > 1 ? 's' : '' }} sur {{ $analyse['fiches']['attendues'] }}).</p>
    @else
        <p class="vide">Aucune fédération n’a encore de subvention finale.</p>
    @endif

    <div class="groupe">
    <h1>6. Comparaison avec la campagne {{ $anneePrecedente ?? 'précédente' }}</h1>
    @if ($comparaison)
        <table class="donnees">
            <tr><th>Indicateur</th><th class="nombre">{{ $anneePrecedente }}</th><th class="nombre">{{ $annee }}</th><th class="nombre">Évolution</th></tr>
            @foreach ($comparaison as [$indicateur, $avant, $maintenant, $evolution])
                <tr><td>{{ $indicateur }}</td><td class="nombre">{{ $avant }}</td><td class="nombre">{{ $maintenant }}</td><td class="nombre">{{ $evolution }}</td></tr>
            @endforeach
        </table>
    @else
        <p class="vide">Première campagne enregistrée sur la plateforme : pas de comparaison possible.</p>
    @endif
    </div>

    <h1>7. Points d’attention</h1>
    @if ($attention)
        <ul class="faits">@foreach ($attention as $point)<li>{{ $point }}</li>@endforeach</ul>
    @else
        <p>{{ $clos ? 'Aucun point d’attention : toutes les fédérations financées ont justifié au moins '.$seuil.' % de leur subvention, sans justification en retard.' : 'Aucune justification en retard à ce jour.' }}</p>
    @endif

    @php $derniere = $parite['derniere']; @endphp
    <div class="groupe">
    <h1>8. Parité</h1>
    @if ($derniere)
        <table class="donnees fixe">
            <tr><th style="width: 34%;">Part des femmes</th>@foreach ($parite['annees'] as $an)<th class="nombre">{{ $an }}</th>@endforeach</tr>
            @foreach (\App\Support\AnalyseParite::INDICATEURS as $cle => $indicateur)
                <tr>
                    <td>{{ $indicateur['libelle'] }}</td>
                    @foreach ($parite['serie'] as $parts)
                        <td class="nombre">{{ $parts[$cle]['total'] > 0 ? AnalyseBudgetaire::pct($parts[$cle]['part']).' ('.$parts[$cle]['femmes'].' / '.$parts[$cle]['total'].')' : '-' }}</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
        <p class="note">D’après les fiches de renseignement transmises ou validées ({{ $parite['fiches'] }} en {{ $derniere }}).</p>
    @else
        <p class="vide">Aucune fiche de renseignement ne déclare de médailles, de cadres formés ou de passages de grade par sexe.</p>
    @endif
    </div>

    <h1>9. Mouvements de catégorie</h1>
    @if ($mouvements['etat'] === 'pret')
        @php $c = $mouvements['comptes']; @endphp
        <p>Par rapport à la campagne {{ $mouvements['precedente']->annee_n1 }} : {{ $c['montee'] }} {{ $c['montee'] > 1 ? 'fédérations montent' : 'fédération monte' }} de catégorie
            et {{ $c['progres'] }} {{ $c['progres'] > 1 ? 'progressent' : 'progresse' }} dans {{ $c['progres'] > 1 ? 'leur' : 'sa' }} catégorie ;
            {{ $c['descente'] }} {{ $c['descente'] > 1 ? 'descendent' : 'descend' }} de catégorie et {{ $c['recul'] }} {{ $c['recul'] > 1 ? 'reculent' : 'recule' }} ;
            {{ $c['stable'] }} {{ $c['stable'] > 1 ? 'gardent' : 'garde' }} le même rang ; {{ $c['entree'] }} {{ $c['entree'] > 1 ? 'entrées' : 'entrée' }} et {{ $c['sortie'] }} {{ $c['sortie'] > 1 ? 'sorties' : 'sortie' }} du classement.</p>
        @php $changements = $mouvements['lignes']->whereIn('sens', ['montee', 'descente', 'entree', 'sortie'])->sortBy(fn ($l) => [array_search($l['sens'], ['montee', 'descente', 'entree', 'sortie']), $l['nom']]); @endphp
        @if ($changements->isNotEmpty())
            <table class="donnees">
                <tr><th>Fédération</th><th class="centre">{{ $mouvements['precedente']->annee_n1 }}</th><th class="centre">{{ $mouvements['courante']->annee_n1 }}</th><th>Évolution</th></tr>
                @foreach ($changements as $l)
                    <tr><td>{{ $l['federation']->federation_name }}</td><td class="centre">{{ $l['avant'] ?? '-' }}</td><td class="centre">{{ $l['maintenant'] ?? '-' }}</td>
                        <td>{{ ['montee' => 'Monte de catégorie', 'descente' => 'Descend de catégorie', 'entree' => 'Entre dans le classement', 'sortie' => 'Sort du classement'][$l['sens']] }}</td></tr>
                @endforeach
            </table>
        @endif
    @else
        <p class="vide">{{ $mouvements['etat'] === 'non_notee' ? 'Catégories pas encore validées pour cette campagne.' : 'Première campagne notée sur la plateforme : pas de comparaison possible.' }}</p>
    @endif

    <h1>10. Délais du circuit</h1>
    @if ($circuit['etapes']->isNotEmpty())
        <table class="donnees">
            <tr><th>Étape</th><th class="nombre">Passages</th><th class="nombre">Durée</th></tr>
            @foreach ($circuit['etapes'] as $e)
                <tr><td>{{ $e['etape'] }}. {{ $e['libelle'] }}</td><td class="nombre">{{ $e['passages'] }}</td><td class="nombre">{{ \App\Support\AnalyseCircuit::duree($e['jours']) }}{{ $e['en_cours'] ? ' (en cours)' : '' }}</td></tr>
            @endforeach
        </table>
    @endif
    @if ($circuit['documents'])
        <table class="donnees">
            <tr><th>Examen par la DSHN</th><th class="nombre">Transmis</th><th class="nombre">Délai moyen</th><th class="nombre">Renvoyés</th><th class="nombre">Allers-retours</th></tr>
            @foreach ($circuit['documents'] as $type => $d)
                <tr><td>{{ $d['libelle'] }} {{ $type === 'rapport_activite' ? $annee - 1 : $annee }}</td><td class="nombre">{{ $d['transmis'] }}</td>
                    <td class="nombre">{{ \App\Support\AnalyseCircuit::duree($d['delai_moyen']) }}</td><td class="nombre">{{ $d['renvoyes'] }} ({{ AnalyseBudgetaire::pct($d['part_renvoyes']) }})</td>
                    <td class="nombre">{{ $d['allers_retours'] !== null ? \App\Support\EvolutionFederation::nb($d['allers_retours']) : '-' }}</td></tr>
            @endforeach
        </table>
    @endif
    @php $j = $circuit['justifications']; @endphp
    <ul class="faits">
        @if ($j['transmises'] > 0)
            <li>Justifications {{ $annee }} : validées par la DGF en {{ \App\Support\AnalyseCircuit::duree($j['delai_moyen']) }} en moyenne ; {{ AnalyseBudgetaire::pct($j['part_renvoyees']) }} renvoyées au moins une fois ; {{ $j['en_attente'] }} en attente d’examen.</li>
        @endif
        @foreach ($circuit['depots'] as $d)
            <li>{{ $d['libelle'] }} : {{ AnalyseBudgetaire::pct($d['part_dernier_jour']) }} des programmes transmis le dernier jour de la session, {{ AnalyseBudgetaire::pct($d['part_trois_derniers']) }} les trois derniers jours.</li>
        @endforeach
        @if ($circuit['lignes_signalees'])
            <li>Sous-axes les plus souvent signalés lors des renvois : {{ collect($circuit['lignes_signalees'])->map(fn ($n, $sousAxe) => $sousAxe.' ('.$n.')')->implode(', ') }}.</li>
        @endif
    </ul>
    @if ($circuit['etapes']->isEmpty() && ! $circuit['documents'] && $j['transmises'] === 0)
        <p class="vide">Pas encore de délais mesurés pour cette campagne.</p>
    @endif
</body>
</html>
