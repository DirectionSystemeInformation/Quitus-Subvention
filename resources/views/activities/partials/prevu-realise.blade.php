{{-- Activité du programme réaménagé justifiée : prévu, réalisé, écart et délai du quitus.
     Utilisé sur la fiche fédération et la fiche DGF. --}}
@php
    $ligne = $activity->programmeLine;
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
@endphp
@if ($ligne)
    @php
        $prevu = $ligne->montant !== null ? (float) $ligne->montant : null;
        $realise = $activity->montant !== null ? (float) $activity->montant : null;
        $ecart = $prevu !== null && $realise !== null ? $realise - $prevu : null;
        // Délai de dépôt : fin réelle déclarée + délai figé sur le quitus.
        $jours = \App\Support\ProgrammeAJustifier::joursPourLigne($ligne);
        $delai = \App\Support\Delais::limite($activity->date_fin, $jours);
        $periodeReelle = match (true) {
            ! $activity->date_debut && ! $activity->date_fin => null,
            ! $activity->date_debut || ! $activity->date_fin || $activity->date_debut->isSameDay($activity->date_fin) => ($activity->date_debut ?? $activity->date_fin)->format('d/m/Y'),
            default => $activity->date_debut->format('d/m/Y').' – '.$activity->date_fin->format('d/m/Y'),
        };
        // Première transmission : un renvoi après correction ne compte pas comme un retard.
        $transmise = $activity->first_submitted_at ?? $activity->submitted_at;
        $enRetard = $delai && (($transmise && $transmise->copy()->startOfDay()->gt($delai)) || (! $transmise && today()->gt($delai)));
    @endphp
    <section class="ad-card ad-prevu" aria-labelledby="adPrevuTitle">
        <h2 id="adPrevuTitle" class="ad-card-title">Prévu au programme réaménagé {{ $ligne->report?->year }}</h2>
        <dl class="ad-compare">
            <div><dt>Montant prévu</dt><dd>{{ $prevu !== null ? $fcfa($prevu) : 'Non renseigné' }}</dd></div>
            <div><dt>Montant réalisé</dt><dd>{{ $realise !== null ? $fcfa($realise) : 'Non renseigné' }}</dd></div>
            <div>
                <dt>Écart</dt>
                <dd @class(['is-over' => $ecart > 0, 'is-under' => $ecart < 0])>
                    @if ($ecart === null)
                        -
                    @elseif ($ecart == 0)
                        Conforme au prévu
                    @else
                        {{ $ecart > 0 ? '+' : '−' }}{{ $fcfa(abs($ecart)) }}
                        @if ($prevu > 0)<small>({{ $ecart > 0 ? '+' : '−' }}{{ number_format(abs($ecart) / $prevu * 100, 0, ',', ' ') }} %)</small>@endif
                    @endif
                </dd>
            </div>
            <div><dt>Période prévue</dt><dd>{{ $ligne->periode() ?? 'Non renseignée' }}</dd></div>
            <div><dt>Période de réalisation</dt><dd>{{ $periodeReelle ?? 'Non renseignée' }}</dd></div>
            <div>
                <dt>Dépôt des pièces</dt>
                <dd @class(['is-over' => $enRetard])>
                    {{ $delai ? 'au plus tard le '.$delai->format('d/m/Y') : \App\Support\Delais::libelle($jours) }}
                    @if ($enRetard)<small>{{ $transmise ? 'transmise après le délai' : 'délai dépassé' }}</small>@elseif ($transmise && $delai)<small>transmise dans le délai</small>@endif
                </dd>
            </div>
        </dl>
    </section>
@else
    <p class="ad-hors-programme">Activité déclarée avant la règle « programme réaménagé » : elle n’est rattachée à aucune activité prévue.</p>
@endif
