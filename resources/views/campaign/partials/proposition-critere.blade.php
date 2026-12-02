{{-- Proposition de la plateforme sous un critère de pondération, et commentaire facultatif en cas d'écart.
     Variables : $prop, $critere, $scoreId, $allocation, $note, $ecart, $commentaire. --}}
@use('App\Support\PropositionPonderation')
@php
    $aNote = $prop['note'] !== null;
    $conforme = $aNote && $note !== '' && $note !== null && abs((float) $note - (float) $prop['note']) < 0.001;
    $nature = $prop['nature'] === 'reprise'
        ? 'Repris'.($prop['annee'] ? ' de '.$prop['annee'] : '')
        : PropositionPonderation::NATURES[$prop['nature']];
@endphp
<div class="prop prop-{{ $prop['nature'] }}" id="{{ $scoreId }}-prop">
    <span class="prop-chip">{{ $nature }}</span>
    <span class="prop-txt">
        @if ($aNote)<b>{{ PropositionPonderation::nb($prop['note']) }}</b> {{ $prop['nature'] === 'reprise' ? '·' : 'proposé ·' }}@endif
        {{ $prop['explication'] }}@if ($prop['provisoire']) <em class="prop-mot-provisoire">(provisoire)</em>@endif
    </span>
    @if ($aNote)
        <span class="prop-etat">
            <span class="prop-ok" data-prop-ok @if (! $conforme) hidden @endif>✓ Conforme</span>
            <button type="button" class="prop-btn" data-prop-reprendre @if ($conforme) hidden @endif
                aria-label="Reprendre la proposition {{ PropositionPonderation::nb($prop['note']) }} pour « {{ $critere['label'] }} »">Reprendre</button>
        </span>
    @else
        <span class="prop-libre">Note libre</span>
    @endif
</div>
@if ($aNote)
    <div class="prop-ecart" data-prop-ecart @if (! $ecart) hidden @endif>
        <label for="{{ $scoreId }}-commentaire"><b>Écart de <span data-prop-ecart-valeur>{{ $note !== '' && $note !== null ? PropositionPonderation::nb(abs((float) $note - (float) $prop['note'])) : '' }}</span> points</b> avec la proposition ({{ PropositionPonderation::nb($prop['note']) }} / {{ 0 + $critere['max'] }}). Vous pouvez préciser pourquoi : ce sera inscrit au journal d’activité.</label>
        <textarea id="{{ $scoreId }}-commentaire" name="commentaires[{{ $allocation->id }}][{{ $critere['slug'] }}]" rows="2" maxlength="500" placeholder="Commentaire facultatif">{{ $commentaire }}</textarea>
    </div>
@endif
