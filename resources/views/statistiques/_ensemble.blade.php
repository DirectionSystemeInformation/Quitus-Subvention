{{-- Vue d'ensemble d'une page de statistiques, à la manière des tableaux de bord d'analyse :
     chiffres clés et leur évolution sur un an, répartitions en barres, tendances, classements.
     Paramètres : $kpis (indicateurs de la page), $evolutions, $comparaison (année de comparaison ou null),
     $donnees (Statistiques::pourExport) et $lienTableaux (URL de la vue « Tableaux »). --}}
@php
    $estMontant = fn (string $titre, string $colonne = '') => str_contains($titre, 'FCFA') || str_contains($colonne, 'FCFA') || $colonne === 'Montant';
    $format = function ($v, bool $montant) {
        if (! is_int($v) && ! is_float($v)) {
            return $v === null || $v === '' ? '-' : $v;
        }
        return $montant ? \App\Support\TableauDeBord::fcfaCourt((float) $v) : \App\Support\Statistiques::decimal((float) $v);
    };
    $series = collect($donnees['tableaux'])->filter(fn ($t) => count($t['colonnes']) === 2);
    $tendances = $series->filter(fn ($t) => preg_match('/par (mois|jour|campagne)/u', $t['titre']));
    $repartitions = $series->diffKeys($tendances);
    $details = collect($donnees['tableaux'])->filter(fn ($t) => count($t['colonnes']) > 2);
@endphp

<section class="ens-kpis" aria-label="Chiffres clés">
    @foreach ($kpis as $i => [$libelle, $valeur, $icone, $teinte, $lien])
        @php $evo = $evolutions[$i] ?? null; @endphp
        @if ($lien)<a href="{{ $lien }}" class="ens-kpi tone-{{ $teinte }}">@else<div class="ens-kpi tone-{{ $teinte }}">@endif
            <span class="ens-kpi-libelle"><i class="bi {{ $icone }}" aria-hidden="true"></i> {{ $libelle }}</span>
            <strong class="ens-kpi-valeur">{{ $valeur }}</strong>
            @if ($evo)
                <span @class(['ens-evo', 'is-favorable' => $evo['favorable'] === true, 'is-defavorable' => $evo['favorable'] === false])
                    title="{{ $comparaison }} : {{ $evo['avant'] }}">
                    @if ($evo['sens'] === 'hausse')<i class="bi bi-arrow-up-right" aria-hidden="true"></i>@elseif ($evo['sens'] === 'baisse')<i class="bi bi-arrow-down-right" aria-hidden="true"></i>@endif
                    {{ $evo['texte'] }} <small>vs {{ $comparaison }}</small>
                </span>
            @elseif ($comparaison)
                <span class="ens-evo is-neutre">pas de comparaison</span>
            @endif
        @if ($lien)</a>@else</div>@endif
    @endforeach
</section>

@if ($repartitions->isNotEmpty() || $tendances->isNotEmpty())
    <div class="ens-grille">
        @foreach ($repartitions as $t)
            @php
                $montant = $estMontant($t['titre'], $t['colonnes'][1]);
                $total = collect($t['lignes'])->sum(fn ($l) => (float) $l[1]);
                $max = collect($t['lignes'])->max(fn ($l) => (float) $l[1]) ?: 1;
            @endphp
            <section class="ens-carte">
                <header><h2>{{ $t['titre'] }}</h2><span>Total : {{ $format($montant ? (float) $total : (int) $total, $montant) }}</span></header>
                <ul class="ens-barres">
                    @foreach (collect($t['lignes'])->sortByDesc(fn ($l) => (float) $l[1])->take(8) as [$etiquette, $v])
                        <li>
                            <span class="ens-barre-libelle">{{ $etiquette }}</span>
                            <span class="ens-barre-valeur">{{ $format($v, $montant) }}@if ($total > 0)<small>{{ \App\Support\Statistiques::decimal((float) $v / $total * 100) }} %</small>@endif</span>
                            <span class="ens-barre" aria-hidden="true"><span style="width: {{ round((float) $v / $max * 100, 1) }}%"></span></span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach

        @foreach ($tendances as $t)
            @php
                $montant = $estMontant($t['titre'], $t['colonnes'][1]);
                $max = collect($t['lignes'])->max(fn ($l) => (float) $l[1]) ?: 1;
                $pic = collect($t['lignes'])->sortByDesc(fn ($l) => (float) $l[1])->first();
            @endphp
            <section class="ens-carte">
                <header><h2>{{ $t['titre'] }}</h2>@if ($pic && (float) $pic[1] > 0)<span>Pic : {{ $pic[0] }} ({{ $format($pic[1], $montant) }})</span>@endif</header>
                <ol class="ens-tendance" role="list">
                    @foreach ($t['lignes'] as [$etiquette, $v])
                        <li title="{{ $etiquette }} : {{ $format($v, $montant) }}">
                            <span class="ens-colonne" aria-hidden="true"><span style="height: {{ max(2, round((float) $v / $max * 100, 1)) }}%"></span></span>
                            <span class="sr-only">{{ $etiquette }} : {{ $format($v, $montant) }}</span>
                            <small aria-hidden="true">{{ $etiquette }}</small>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endforeach
    </div>
@endif

@foreach ($details as $t)
    <section class="ens-carte ens-detail">
        <header><h2>{{ $t['titre'] }}</h2>@if (count($t['lignes']) > 5)<a href="{{ $lienTableaux }}">Voir les {{ count($t['lignes']) }} lignes</a>@endif</header>
        <div class="table-responsive">
            <table class="market-table stats-table" data-pagination="non">
                <thead><tr>@foreach (array_slice($t['colonnes'], 0, 5) as $colonne)<th scope="col">{{ $colonne }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach (array_slice($t['lignes'], 0, 5) as $ligne)
                        <tr>@foreach (array_slice(array_values($ligne), 0, 5) as $j => $v)<td @class(['is-amount' => is_int($v) || is_float($v)])>{{ $format($v, $estMontant($t['titre'], $t['colonnes'][$j] ?? '')) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endforeach
