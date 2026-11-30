{{-- Notation d'une fédération : une rubrique par bloc, total et catégorie en direct.
     Variables : $campaign, $allocation, $rubriques, $criteres. --}}
<form method="POST" action="{{ route('campagnes.ponderation.update', $campaign) }}" id="ponderationForm" data-campaign-edit>
    @csrf
    <div class="score-federation-page" data-allocation-row data-allocation-id="{{ $allocation->id }}">
        <div class="score-rubrics">
            @foreach ($rubriques as $rubrique)
                <fieldset class="score-rubric" data-rubrique>
                    <legend>
                        <span class="score-rubric-name">{{ $rubrique['rubrique'] }}</span>
                        <span class="score-rubric-total"><span data-rubrique-total>{{ 0 + collect($rubrique['criteres'])->sum(fn ($critere) => (float) ($allocation->criteres_scores[$critere['slug']] ?? 0)) }}</span> / {{ 0 + $rubrique['rubrique_max'] }}</span>
                    </legend>
                    <div class="score-criteria">
                        @foreach ($rubrique['criteres'] as $critere)
                            @php $scoreId = 'score-'.$critere['slug']; @endphp
                            <div class="score-criterion">
                                <label for="{{ $scoreId }}">{{ $critere['label'] }}</label>
                                <div class="score-input-wrap">
                                    <input id="{{ $scoreId }}" type="number" step="0.5" min="0" max="{{ $critere['max'] }}" name="scores[{{ $allocation->id }}][{{ $critere['slug'] }}]" value="{{ old('scores.'.$allocation->id.'.'.$critere['slug'], $allocation->criteres_scores[$critere['slug']] ?? '') }}" class="form-input critere-input" aria-describedby="{{ $scoreId }}-max" placeholder="–">
                                    <span id="{{ $scoreId }}-max">/ {{ 0 + $critere['max'] }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
    </div>
    <div class="creation-actions campaign-save-bar">
        <p data-campaign-save-state data-propre="Les critères laissés vides comptent 0." data-modifie="Modifications non enregistrées." role="status">Les critères laissés vides comptent 0.</p>
        <a href="{{ route('campagnes.show', $campaign) }}#ponderation" class="btn">Retour à la liste</a>
        <button type="submit" class="btn primary">Enregistrer les scores</button>
    </div>
</form>
