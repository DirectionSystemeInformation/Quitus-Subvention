{{-- Vue « Tableaux » : chiffres clés puis chaque tableau de données (paginés par 10). $donnees : Statistiques::pourExport(). --}}
@php
    $estMontant = fn (string $titre, string $colonne) => str_contains($colonne, 'FCFA') || $colonne === 'Montant' || (str_contains($titre, 'FCFA') && $colonne !== 'Libellé');
    $format = function ($v, bool $montant) {
        if (! is_int($v) && ! is_float($v)) {
            return $v === null || $v === '' ? '-' : $v;
        }
        return $montant ? number_format((float) $v, 0, ',', ' ').' FCFA' : \App\Support\Statistiques::decimal((float) $v);
    };
@endphp
<section class="ens-carte">
    <header><h2>Chiffres clés</h2></header>
    <div class="table-responsive">
        <table class="market-table stats-table">
            <thead><tr><th scope="col">Indicateur</th><th scope="col" class="is-amount">Valeur</th></tr></thead>
            <tbody>@foreach ($donnees['indicateurs'] as [$libelle, $v])<tr><td>{{ $libelle }}</td><td class="is-amount">{{ $v }}</td></tr>@endforeach</tbody>
        </table>
    </div>
</section>
@forelse ($donnees['tableaux'] as $t)
    <section class="ens-carte">
        <header><h2>{{ $t['titre'] }}</h2><span>{{ count($t['lignes']) }} ligne{{ count($t['lignes']) > 1 ? 's' : '' }}</span></header>
        <div class="table-responsive">
            <table class="market-table stats-table" data-pagination="10">
                <thead><tr>@foreach ($t['colonnes'] as $colonne)<th scope="col">{{ $colonne }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($t['lignes'] as $ligne)
                        <tr>@foreach (array_values($ligne) as $j => $v)<td @class(['is-amount' => is_int($v) || is_float($v)])>{{ $format($v, $estMontant($t['titre'], $t['colonnes'][$j] ?? '')) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@empty
    <div class="dash-empty"><i class="bi bi-table" aria-hidden="true"></i>Aucune donnée pour ces critères.</div>
@endforelse
