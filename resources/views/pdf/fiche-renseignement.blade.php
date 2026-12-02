@php
    /** @var \App\Models\FicheRenseignement $fiche */
    $f = $fiche;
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

    @include('pdf.partials.fiche-tableaux', ['f' => $f])
</body>
</html>
