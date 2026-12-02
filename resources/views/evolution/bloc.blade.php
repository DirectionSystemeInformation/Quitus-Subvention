{{-- Évolution d'une fédération sur les dernières campagnes (App\Support\EvolutionFederation).
     Variables : $evolution ; $compact (facultatif : colonnes réduites, panneau de la pondération).
     Sans score ni rang quand $evolution['avec_score'] est faux (vue de la fédération). --}}
@use('App\Support\EvolutionFederation')
@use('App\Support\TableauDeBord')
@php
    $compact = $compact ?? false;
    $avecScore = $evolution['avec_score'];
    $lignes = $evolution['lignes'];
    $m = fn ($v) => $v !== null ? str_replace(' FCFA', '', TableauDeBord::fcfaCourt($v)) : null;
    $pct = fn ($v, $l) => $v !== null ? EvolutionFederation::nb($v, 0).' %' : ($l['en_cours'] ? 'en cours' : '-');
    $courbeScore = $avecScore ? EvolutionFederation::courbe($lignes->mapWithKeys(fn ($l) => [$l['annee'] => $l['score']])->all(), '#007a3d') : null;
    $courbeSubvention = EvolutionFederation::courbe($lignes->mapWithKeys(fn ($l) => [$l['annee'] => $l['final']])->all(), '#b8860b');
    $anneesDe = fn (string $cle) => $lignes->filter(fn ($l) => $l[$cle] !== null)->pluck('annee');
    $dernier = fn (string $cle) => $lignes->filter(fn ($l) => $l[$cle] !== null)->last();
@endphp
<div @class(['evolution', 'is-compact' => $compact])>
    @if ($lignes->isEmpty())
        <p class="evolution-vide">Aucune campagne enregistrée pour le moment.</p>
    @else
        @if ($evolution['synthese'])
            <p class="evolution-synthese">{!! preg_replace('/^(En progression\.|En recul\.|Stable\.|Évolution contrastée\.)/u', '<strong>$1</strong>', e($evolution['synthese'])) !!}</p>
        @endif

        @if ($courbeScore || $courbeSubvention)
            <div class="evolution-courbes">
                @if ($courbeScore)
                    <figure class="evolution-courbe">
                        <figcaption><span>Score de pondération</span><strong>{{ EvolutionFederation::nb($dernier('score')['score']) }}</strong></figcaption>
                        {!! $courbeScore !!}
                        <div class="evolution-annees">@foreach ($anneesDe('score') as $a)<span>{{ $a }}</span>@endforeach</div>
                    </figure>
                @endif
                @if ($courbeSubvention)
                    <figure class="evolution-courbe">
                        <figcaption><span>Subvention finale (FCFA)</span><strong>{{ $m($dernier('final')['final']) }}</strong></figcaption>
                        {!! $courbeSubvention !!}
                        <div class="evolution-annees">@foreach ($anneesDe('final') as $a)<span>{{ $a }}</span>@endforeach</div>
                    </figure>
                @endif
            </div>
        @endif

        <div class="evolution-table-wrap">
            <table class="evolution-table">
                <caption class="sr-only">Évolution campagne par campagne</caption>
                <thead>
                    <tr>
                        <th scope="col">Campagne</th>
                        @if ($avecScore)<th scope="col">Score</th>@endif
                        <th scope="col">{{ $avecScore ? 'Proposé' : 'Subvention' }}</th>
                        @if ($avecScore)<th scope="col">Final</th>@endif
                        @unless ($compact)<th scope="col">Réalisation</th>@endunless
                        <th scope="col">Exécution</th>
                        @unless ($compact)<th scope="col">Quitus</th>@endunless
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lignes as $l)
                        <tr @class(['is-courante' => $l['en_cours']])>
                            <th scope="row">{{ $l['annee'] }}@if ($l['en_cours'])<small>en cours</small>@endif</th>
                            @if (! $l['retenue'])
                                <td colspan="{{ ($avecScore ? 3 : 1) + ($compact ? 1 : 3) }}" class="evolution-non-retenue">Non retenue pour cette campagne</td>
                            @else
                                @if ($avecScore)
                                    <td>{{ $l['score'] !== null ? EvolutionFederation::nb($l['score']) : '-' }}@if ($l['categorie'] || $l['rang'])<small>{{ collect([$l['categorie'], $l['rang'] ? $l['rang'].($l['rang'] === 1 ? 'ᵉʳ' : 'ᵉ').' / '.$l['effectif'] : null])->filter()->implode(' · ') }}</small>@endif</td>
                                    <td>{{ $m($l['propose']) ?? '-' }}<small>{{ $l['arbitre'] !== null ? $m($l['arbitre']).' arbitré' : ($l['en_cours'] && $l['propose'] !== null ? 'à arbitrer' : '') }}</small></td>
                                    <td>{{ $m($l['final']) ?? '-' }}</td>
                                @else
                                    <td>{{ $m($l['final']) ?? ($l['en_cours'] ? 'en cours' : '-') }}@if ($l['final'] === null && $l['propose'] !== null)<small>{{ $m($l['propose']) }} proposé</small>@endif</td>
                                @endif
                                @unless ($compact)<td>{{ $pct($l['realisation'], $l) }}</td>@endunless
                                <td>{{ $pct($l['execution'], $l) }}</td>
                                @unless ($compact)
                                    <td>{{ $l['quitus'] ? 'Délivré' : ($l['en_cours'] ? '-' : 'Non délivré') }}@if ($l['delai'] !== null)<small>{{ EvolutionFederation::nb($l['delai'], 0) }} % dans le délai</small>@endif</td>
                                @endunless
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="evolution-note">Montants en FCFA (M : millions). Réalisation : fiche de renseignement de l’exercice. Exécution : montant justifié et validé par la DGF, rapporté au programme réaménagé.</p>
    @endif
</div>
