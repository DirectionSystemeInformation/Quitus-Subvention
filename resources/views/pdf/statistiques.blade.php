@php
    $valeur = function ($v, string $colonne) {
        if (is_int($v) || is_float($v)) {
            return str_contains($colonne, 'FCFA') || $colonne === 'Montant'
                ? number_format((float) $v, 0, ',', ' ')
                : (fmod((float) $v, 1.0) == 0.0 ? number_format((float) $v, 0, ',', ' ') : number_format((float) $v, 1, ',', ' '));
        }

        return $v ?? '-';
    };
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $titre }}</title>
    <style>
        @page { margin: 1.5cm 1.6cm 1.8cm; }
        body { font-family: Helvetica, Arial, sans-serif; color: #111; font-size: 9.5pt; line-height: 1.35; }
        table.entete { width: 100%; border-collapse: collapse; font-family: 'Times New Roman', Times, serif; }
        table.entete td { vertical-align: top; padding: 0; font-weight: bold; font-size: 10pt; }
        .ministere { width: 58%; text-align: center; }
        .sep { font-weight: normal; letter-spacing: 1px; line-height: 1; margin: 1px 0 2px; }
        .etat { text-align: center; }
        .devise { display: block; margin-top: 2px; font-size: 9pt; font-style: italic; font-weight: normal; }
        h1 { margin: 22px 0 4px; text-align: center; font-size: 15pt; text-transform: uppercase; letter-spacing: .5px; }
        .sous-titre { text-align: center; margin: 0 0 16px; font-size: 10.5pt; }
        h2 { margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1.5px solid #006233; color: #006233; font-size: 11pt; page-break-after: avoid; }
        table.donnees { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        table.donnees th, table.donnees td { border: 1px solid #b7c4bc; padding: 4px 6px; vertical-align: top; }
        table.donnees th { background: #eef4f0; text-align: left; font-size: 8.8pt; }
        table.donnees td.n { text-align: right; white-space: nowrap; }
        table.indicateurs td { width: 50%; }
        .pied { position: fixed; bottom: -1.2cm; left: 0; right: 0; font-size: 7.5pt; color: #666; }
        .pied .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="pied">{{ $titre }} - plateforme Quitus - généré le {{ $genereLe->format('d/m/Y à H:i') }}@if ($auteur) par {{ $auteur->name }}@endif <span style="float: right;">Page <span class="page"></span></span></div>

    <table class="entete">
        <tr>
            <td class="ministere">
                MINISTERE DES SPORTS,<br>DE LA JEUNESSE ET DE L’EMPLOI
                <div class="sep">------------------</div>
                SECRETARIAT GENERAL
                <div class="sep">------------------</div>
                DIRECTION GENERALE DES SPORTS<br>ET DES LOISIRS
            </td>
            <td class="etat">BURKINA FASO<span class="devise">La Patrie ou la Mort, nous Vaincrons</span></td>
        </tr>
    </table>

    <h1>{{ $titre }}</h1>
    <p class="sous-titre">{{ $sousTitre }}</p>

    <h2>Chiffres clés</h2>
    @if (collect($donnees['indicateurs'])->contains(fn ($ligne) => count($ligne) > 2))
        {{-- Avec la comparaison à l'année précédente. --}}
        <table class="donnees">
            <thead><tr><th>Indicateur</th><th>Valeur</th><th>En {{ $donnees['comparaison'] ?? 'N-1' }}</th><th>Évolution</th></tr></thead>
            <tbody>
                @foreach ($donnees['indicateurs'] as [$libelle, $v, $avant, $evolution])
                    <tr><td>{{ $libelle }}</td><td class="n"><strong>{{ $v }}</strong></td><td class="n">{{ $avant }}</td><td class="n">{{ $evolution }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @else
        <table class="donnees indicateurs"><tbody>
            @foreach (array_chunk($donnees['indicateurs'], 2) as $paire)
                <tr>@foreach ($paire as [$libelle, $v])<td>{{ $libelle }} : <strong>{{ $v }}</strong></td>@endforeach @if (count($paire) === 1)<td></td>@endif</tr>
            @endforeach
        </tbody></table>
    @endif

    @foreach ($donnees['tableaux'] as $tableau)
        <h2>{{ $tableau['titre'] }}</h2>
        <table class="donnees">
            <thead><tr>@foreach ($tableau['colonnes'] as $colonne)<th>{{ $colonne }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($tableau['lignes'] as $ligne)
                    <tr>@foreach (array_values($ligne) as $i => $v)<td @class(['n' => is_int($v) || is_float($v)])>{{ $valeur($v, $tableau['colonnes'][$i] ?? '') }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</body>
</html>
