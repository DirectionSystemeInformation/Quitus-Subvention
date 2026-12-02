{{-- Aide à la pondération : bandeau des notes proposées par la plateforme.
     Variables : $propositions, $criteres, $allocation, $pointsMax, $paliers. --}}
@use('App\Support\PropositionPonderation')
@php
    $annee = $propositions['annee'];
    $natures = $propositions['natures'];
    $total = $propositions['total'];
    $palier = $total > 0 ? collect($paliers)->filter(fn ($p) => $total >= (float) $p['seuil_min'])->sortByDesc('seuil_min')->first() : null;
    $vides = collect($criteres)->filter(fn ($c) => ($propositions['criteres'][$c['slug']]['note'] ?? null) !== null
        && in_array($allocation->criteres_scores[$c['slug']] ?? null, [null, ''], true))->count();
    $legende = [
        'calcul' => 'à partir de la fiche, du rapport, du programme et des justifications',
        'indice' => 'donnée utile, à apprécier',
        'reprise' => 'donnée stable : note de la dernière campagne, à confirmer',
    ];
@endphp
<section class="prop-banniere" aria-labelledby="prop-titre" data-prop-banniere>
    <div class="prop-banniere-haut">
        <div>
            <h2 id="prop-titre">Notes proposées par la plateforme</h2>
            <p>{{ $propositions['nombre'] }} critère{{ $propositions['nombre'] > 1 ? 's' : '' }} sur {{ count($criteres) }} {{ $propositions['nombre'] > 1 ? 'ont' : 'a' }} une proposition, calculée à partir du dossier {{ $annee }} de la fédération. La note reste la vôtre : reprenez la proposition ou saisissez votre propre note.</p>
        </div>
        <p class="prop-total">Total des propositions<strong>{{ PropositionPonderation::nb($total) }} / {{ 0 + $pointsMax }}</strong>{{ $palier ? 'catégorie '.$palier['code'] : 'non classée' }}</p>
    </div>

    <dl class="prop-legende">
        @foreach ($legende as $nature => $texte)
            @if (! empty($natures[$nature]))
                <dt><span class="prop prop-{{ $nature }}"><span class="prop-chip">{{ $nature === 'reprise' ? 'Repris' : PropositionPonderation::NATURES[$nature] }}</span></span></dt>
                <dd>{{ $natures[$nature] }} critère{{ $natures[$nature] > 1 ? 's' : '' }} : {{ $texte }}</dd>
            @endif
        @endforeach
    </dl>

    @if (! $propositions['fiche'])
        <p class="prop-alerte">Aucune fiche de renseignement {{ $annee }} transmise : les critères tirés de la fiche n’ont pas de proposition.</p>
    @elseif ($propositions['provisoire'])
        <p class="prop-alerte">Fiche de renseignement {{ $annee }} <strong>pas encore validée</strong> : les propositions tirées de la fiche sont provisoires.</p>
    @endif

    <div class="prop-actions">
        <button type="button" class="btn primary" data-prop-reprendre-tout @disabled($vides === 0)>
            <span data-prop-vides-libelle>Reprendre les propositions des {{ $vides }} critère{{ $vides > 1 ? 's' : '' }} vide{{ $vides > 1 ? 's' : '' }}</span>
        </button>
        <a href="{{ role_route('ponderation.index') }}#propositions" class="btn" target="_blank" rel="noopener">Voir les règles de calcul</a>
    </div>
</section>
