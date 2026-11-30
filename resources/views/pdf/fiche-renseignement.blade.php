@use('App\Models\FicheRenseignement', 'Fiche')
@php
    /** @var \App\Models\FicheRenseignement $fiche */
    $f = $fiche;
    $v = fn (string $chemin) => $f->valeur($chemin);
    $n = fn (string $chemin) => $v($chemin) === null ? '' : number_format((float) $v($chemin), 0, ',', ' ');
    $pct = fn ($taux) => $taux !== null ? str_replace('.', ',', $taux).' %' : '';
    $provisoire = $f->statut !== 'validee';
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Fiche de renseignement {{ $f->annee }} : {{ $f->federation->federation_name }}</title>
    {{-- Reprend le modèle DSHN « Évaluation annuelle d'exécution des programmes d'activités des fédérations ». --}}
    <style>
        @page { margin: 1.1cm 1.3cm 1.4cm; }
        body { font-family: Helvetica, Arial, sans-serif; color: #000; font-size: 9.5pt; line-height: 1.3; }
        table.entete { width: 100%; border-collapse: collapse; font-family: 'Times New Roman', Times, serif; }
        table.entete td { vertical-align: top; padding: 0; font-weight: bold; font-size: 9.5pt; }
        .ministere { width: 58%; text-align: center; }
        .ministere .sep { font-weight: normal; letter-spacing: 1px; line-height: 1; margin: 1px 0 2px; }
        .etat { text-align: center; }
        .etat .devise { display: block; margin-top: 2px; font-size: 9pt; font-style: italic; }

        .federation { margin: 10px 0 2px; font-size: 13pt; font-weight: bold; text-transform: uppercase; text-align: center; }
        h1 { margin: 0 0 4px; font-size: 11.5pt; text-align: center; font-weight: bold; }
        .annee { margin: 0 0 8px; text-align: center; font-size: 10pt; }
        h2 { margin: 10px 0 4px; font-size: 10.5pt; font-weight: bold; }

        table.grille { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.grille th, table.grille td { border: 1px solid #000; padding: 3px 3px; text-align: center; vertical-align: middle; font-size: 8.5pt; }
        table.grille th { font-weight: bold; background: #f0f0f0; }
        table.grille td.valeur { height: 16px; font-size: 9pt; }
        table.grille .titre-ligne { background: #e2e2e2; font-weight: bold; text-transform: uppercase; }
        table.genre th, table.genre td { padding: 3px 1px; font-size: 7.5pt; }

        .texte { margin: 0 0 2px; min-height: 24px; padding: 6px 8px; border: 1px solid #000; white-space: pre-line; font-size: 9pt; }
        .pied { position: fixed; bottom: -0.95cm; left: 0; right: 0; font-size: 7.5pt; color: #555; }
        .pied .droite { float: right; }
        .filigrane { position: fixed; top: 40%; left: 0; right: 0; text-align: center; font-size: 64pt; font-weight: bold; color: #ececec; transform: rotate(-30deg); z-index: -1; }
    </style>
</head>
<body>
    @if ($provisoire)
        <div class="filigrane">PROVISOIRE</div>
    @endif
    <div class="pied">
        <span>{{ $f->phraseStatut() }}</span>
        <span class="droite">Plateforme Quitus · édité le {{ now()->format('d/m/Y à H:i') }}</span>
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

    <p class="federation">{{ $f->federation->federation_name }}</p>
    <h1>Évaluation annuelle d’exécution des programmes d’activités des fédérations</h1>
    <p class="annee">Année {{ $f->annee }}</p>

    <h2>1. Exécution des programmes d’activités</h2>
    <table class="grille">
        <tr>
            @foreach (Fiche::EXECUTION as $libelle)<th colspan="2">{{ $libelle }}</th>@endforeach
            <th rowspan="2">Taux de réalisation</th>
        </tr>
        <tr>@foreach (Fiche::EXECUTION as $libelle)<th>Nat</th><th>Inter</th>@endforeach</tr>
        <tr>
            @foreach (array_keys(Fiche::EXECUTION) as $cle)<td class="valeur">{{ $n("execution.$cle.nat") }}</td><td class="valeur">{{ $n("execution.$cle.inter") }}</td>@endforeach
            <td class="valeur">{{ $pct($f->tauxRealisation()) }}</td>
        </tr>
    </table>

    <h2>2. Financements</h2>
    <table class="grille">
        <tr>
            <th rowspan="2">Subvention</th>
            <th colspan="2">Ressources financières mobilisées</th>
            <th rowspan="2">Montant total</th>
            <th rowspan="2">Nombre de partenaires</th>
            <th rowspan="2">Taux d’autofinancement</th>
        </tr>
        <tr><th>Fonds propres</th><th>Apport partenaires</th></tr>
        <tr>
            <td class="valeur">{{ $n('financements.subvention') }}</td>
            <td class="valeur">{{ $n('financements.fonds_propres') }}</td>
            <td class="valeur">{{ $n('financements.apport_partenaires') }}</td>
            <td class="valeur">{{ $f->montantTotal() > 0 ? number_format($f->montantTotal(), 0, ',', ' ') : '' }}</td>
            <td class="valeur">{{ $n('financements.nb_partenaires') }}@if ($v('financements.partenaires'))<br><small>{{ $v('financements.partenaires') }}</small>@endif</td>
            <td class="valeur">{{ $pct($f->tauxAutofinancement()) }}</td>
        </tr>
    </table>

    <h2>3. Performance sportive</h2>
    <table class="grille genre">
        <tr><td colspan="24" class="titre-ligne">Nombre de compétitions</td></tr>
        <tr>@foreach (Fiche::NIVEAUX as $libelle)<th colspan="6">{{ mb_strtoupper($libelle) }}</th>@endforeach</tr>
        <tr>@foreach (array_keys(Fiche::NIVEAUX) as $niveau)<td colspan="6" class="valeur">{{ $n("performance.competitions.$niveau") }}</td>@endforeach</tr>
        <tr><td colspan="24" class="titre-ligne">Nombre de médailles obtenues</td></tr>
        <tr>@foreach (Fiche::NIVEAUX as $niveau => $l)@foreach (Fiche::METAUX as $metal)<th colspan="2">{{ $metal }}</th>@endforeach @endforeach</tr>
        <tr>@foreach (array_keys(Fiche::NIVEAUX) as $niveau)@foreach (array_keys(Fiche::METAUX) as $metal)<td colspan="2" class="valeur">{{ $n("performance.medailles.$niveau.$metal") }}</td>@endforeach @endforeach</tr>
        <tr><td colspan="24" class="titre-ligne">Nombre de médaillés par genre</td></tr>
        <tr>@foreach (Fiche::NIVEAUX as $niveau => $l)@foreach (Fiche::METAUX as $metal)<th>G</th><th>F</th>@endforeach @endforeach</tr>
        <tr>@foreach (array_keys(Fiche::NIVEAUX) as $niveau)@foreach (array_keys(Fiche::METAUX) as $metal)<td class="valeur">{{ $n("performance.medailles_genre.$niveau.$metal.g") }}</td><td class="valeur">{{ $n("performance.medailles_genre.$niveau.$metal.f") }}</td>@endforeach @endforeach</tr>
        <tr><td colspan="24" style="text-align: left; font-weight: bold;">T = {{ $f->totalMedailles() }} médaille{{ $f->totalMedailles() > 1 ? 's' : '' }}</td></tr>
    </table>

    <h2>4. Gouvernance</h2>
    <table class="grille">
        <tr><th colspan="4">Nombre d’instances</th><th colspan="4">Renforcement de capacités</th></tr>
        <tr>
            @foreach (Fiche::INSTANCES as $libelle)<th rowspan="2">{{ $libelle }}</th>@endforeach
            <th colspan="2">Formations / stages = {{ (int) $v('gouvernance.formations.hommes') + (int) $v('gouvernance.formations.femmes') }}</th>
            <th colspan="2">Passages de grade = {{ (int) $v('gouvernance.passages_grade.hommes') + (int) $v('gouvernance.passages_grade.femmes') }}</th>
        </tr>
        <tr><th>Hommes</th><th>Femmes</th><th>Hommes</th><th>Femmes</th></tr>
        <tr>
            @foreach (array_keys(Fiche::INSTANCES) as $instance)<td class="valeur">{{ $n("gouvernance.instances.$instance") }}</td>@endforeach
            <td class="valeur">{{ $n('gouvernance.formations.hommes') }}</td><td class="valeur">{{ $n('gouvernance.formations.femmes') }}</td>
            <td class="valeur">{{ $n('gouvernance.passages_grade.hommes') }}</td><td class="valeur">{{ $n('gouvernance.passages_grade.femmes') }}</td>
        </tr>
    </table>

    <h2>Contraintes de réalisation :</h2>
    <div class="texte">{{ $v('contraintes') }}</div>
    <h2>Observations :</h2>
    <div class="texte">{{ $v('observations') }}</div>
</body>
</html>
