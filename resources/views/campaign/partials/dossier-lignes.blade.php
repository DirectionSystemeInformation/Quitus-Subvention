{{-- Lignes d'un rapport ou d'un programme, par axe (panneau de la pondération).
     Variables : $document (Report avec budgetLines). --}}
@php
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $axes = $document->budgetLines->groupBy(fn ($l) => $l->axe_label ?: 'Axe '.$l->axe);
@endphp
<div class="dossier-resume">
    <dl class="dossier-indicateurs">
        <div><dt>Activités</dt><dd>{{ $document->budgetLines->count() }}</dd></div>
        <div><dt>Montant total</dt><dd>{{ $fcfa($document->budgetLines->sum('montant')) }}</dd></div>
    </dl>
    @forelse ($axes as $axe => $lignes)
        <h4 class="dossier-axe"><span>{{ \Illuminate\Support\Str::after($axe, ': ') ?: $axe }}</span><span>{{ $fcfa($lignes->sum('montant')) }}</span></h4>
        <ul class="dossier-lignes">
            @foreach ($lignes as $ligne)
                <li>
                    <span class="dossier-lignes-nom"><span class="dossier-code">{{ $ligne->sous_axe_code }}</span> {{ $ligne->designation ?: $ligne->sous_axe_label }}</span>
                    <span class="dossier-lignes-montant">{{ $fcfa($ligne->montant) }}</span>
                    @if ($ligne->periode())<small>{{ $ligne->periode() }}</small>@endif
                </li>
            @endforeach
        </ul>
    @empty
        <p class="dossier-vide">Aucune activité renseignée.</p>
    @endforelse
</div>
