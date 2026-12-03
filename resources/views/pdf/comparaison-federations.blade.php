{{-- Comparaison de 2 à 4 fédérations d'une campagne (PDF pour la séance du comité) : mêmes lignes que la page du
     comparateur (ComparateurFederations::pour()), même en-tête que les autres documents ; uniquement des tableaux. --}}
@php
    $colonnes = $comparaison['colonnes'];
    $largeur = round(66 / max(1, $colonnes->count()), 2);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Comparaison de fédérations · campagne {{ $campaign->annee_n1 }}</title>
    <style>
        @page { margin: 1.1cm 1.2cm 1.4cm; }
        body { font-family: Helvetica, Arial, sans-serif; color: #111; font-size: 9pt; line-height: 1.3; }
        table.entete { width: 100%; border-collapse: collapse; font-family: 'Times New Roman', Times, serif; }
        table.entete td { vertical-align: top; padding: 0; font-weight: bold; font-size: 9pt; }
        .ministere { width: 58%; text-align: center; }
        .ministere .sep { font-weight: normal; letter-spacing: 1px; line-height: 1; margin: 1px 0 2px; }
        .etat { text-align: center; }
        .etat .devise { display: block; margin-top: 2px; font-size: 8.5pt; font-style: italic; }
        .ruban { height: 5px; margin: 8px 0 0; background: #ef2b2d; border-bottom: 5px solid #009e49; }
        .titre { margin: 12px 0 2px; text-align: center; font-size: 15pt; font-weight: bold; color: #00602f; }
        .meta { margin: 0 0 10px; text-align: center; font-size: 8.5pt; color: #444; }
        table.comparaison { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.comparaison th, table.comparaison td { border: 1px solid #bbb; padding: 2px 5px; vertical-align: top; font-size: 8.3pt; }
        table.comparaison tbody { page-break-inside: avoid; }
        table.comparaison tr { page-break-inside: avoid; }
        table.comparaison thead th { background: #00602f; color: #fff; text-align: left; }
        table.comparaison thead th small { display: block; font-weight: normal; font-size: 8pt; }
        table.comparaison tr.section td { background: #eef4f0; color: #00602f; font-weight: bold; text-transform: uppercase; font-size: 8pt; }
        table.comparaison td.libelle { color: #333; font-weight: bold; }
        table.comparaison td.meilleure { background: #e3f3e9; color: #00602f; font-weight: bold; }
        .note { margin: 8px 0 0; color: #555; font-size: 8pt; }
        .pied { position: fixed; bottom: -0.9cm; left: 0; right: 0; font-size: 7.5pt; color: #555; border-top: 1px solid #ccc; padding-top: 3px; }
        .pied .droite { float: right; }
        .pied .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="pied">
        <span>Comparaison de fédérations · campagne {{ $campaign->annee_n1 }} · éditée le {{ now()->format('d/m/Y à H:i') }}{{ $auteur ? ' par '.$auteur->name : '' }}</span>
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

    <p class="titre">Comparaison de fédérations · campagne {{ $campaign->annee_n1 }}</p>
    <p class="meta">Classement et score par rubrique, subvention, exécution et médailles {{ $comparaison['annee'] - 1 }} · situation au {{ today()->format('d/m/Y') }}</p>

    <table class="comparaison">
        <thead>
            <tr>
                <th style="width: 34%;">Indicateur</th>
                @foreach ($colonnes as $f)
                    <th style="width: {{ $largeur }}%;">{{ $f['federation']->federation_name }}@if ($f['categorie'])<small>Catégorie {{ $f['categorie'] }}</small>@endif</th>
                @endforeach
            </tr>
        </thead>
        @foreach ($comparaison['sections'] as $section)
            <tbody>
                <tr class="section"><td colspan="{{ $colonnes->count() + 1 }}">{{ $section['titre'] }}</td></tr>
                @foreach ($section['lignes'] as $ligne)
                    @php $meilleure = \App\Support\ComparateurFederations::meilleure($ligne); @endphp
                    <tr>
                        <td class="libelle">{{ $ligne['libelle'] }}</td>
                        @foreach ($ligne['valeurs'] as $i => $valeur)
                            <td @class(['meilleure' => $meilleure === $i])>{{ $valeur }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        @endforeach
    </table>
    <p class="note">En vert, la meilleure valeur de la ligne quand une seule fédération l’atteint. Exécution et médailles : fiches de renseignement, bilans prévu / réalisé et justifications {{ $comparaison['annee'] - 1 }}. Athlètes : profils validés dans le portail Suivi des talents.</p>
</body>
</html>
