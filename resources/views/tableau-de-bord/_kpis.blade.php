{{-- Bandeau d'indicateurs : $kpis = [[libellé, valeur, icône bi-*, teinte, lien|null], ...] --}}
<section class="dash-kpis" aria-label="Indicateurs clés">
    @foreach ($kpis as [$libelle, $valeur, $icone, $teinte, $lien])
        @if ($lien)
            <a class="dash-kpi" href="{{ $lien }}">
        @else
            <div class="dash-kpi">
        @endif
            <span class="dash-kpi-icon tone-{{ $teinte }}" aria-hidden="true"><i class="bi {{ $icone }}"></i></span>
            <span class="dash-kpi-text"><strong>{{ $valeur }}</strong><small>{{ $libelle }}</small></span>
        @if ($lien)</a>@else</div>@endif
    @endforeach
</section>
