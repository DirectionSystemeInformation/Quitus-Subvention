{{-- Choix de la présentation : $vue (active), $base (URL de la page), $requete (paramètres à conserver), $vues ([clé => libellé]). --}}
@php
    $vues ??= \App\Support\Statistiques::VUES;
    $icones = ['ensemble' => 'bi-speedometer2', 'graphiques' => 'bi-bar-chart-line', 'tableaux' => 'bi-table', 'budget' => 'bi-cash-coin', 'activites' => 'bi-diagram-3', 'parite' => 'bi-gender-ambiguous', 'circuit' => 'bi-hourglass-split','chronologie' => 'bi-clock-history', 'tableau' => 'bi-table'];
@endphp
<nav class="vue-bascule" aria-label="Présentation">
    @foreach ($vues as $cle => $libelle)
        <a href="{{ $base }}?{{ http_build_query(array_filter($requete ?? []) + ['vue' => $cle]) }}" @class(['vue-bascule-option', 'is-active' => $vue === $cle])
            @if ($vue === $cle) aria-current="page" @endif><i class="bi {{ $icones[$cle] ?? 'bi-eye' }}" aria-hidden="true"></i> {{ $libelle }}</a>
    @endforeach
</nav>
