{{-- Bilan prévu / réalisé d'une année (App\Support\BilanPrevuRealise).
     Variables : $bilan ; $compact (panneau de la pondération) ou tableau complet (page du rapport). --}}
@php
    $compact ??= false;
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $pct = fn ($taux) => $taux === null ? '–' : str_replace('.', ',', (string) (0 + $taux)).' %';
    $ecart = function (?float $ecart, float $prevu) use ($fcfa) {
        if ($ecart === null) {
            return '–';
        }
        if (abs($ecart) < 0.5) {
            return 'Conforme';
        }

        return ($ecart > 0 ? '+' : '−').$fcfa(abs($ecart)).($prevu > 0 ? ' ('.($ecart > 0 ? '+' : '−').number_format(abs($ecart) / $prevu * 100, 0, ',', ' ').' %)' : '');
    };
    // Tableau complet : montants sans « FCFA » (indiqué dans l'en-tête), pourcentage sous l'écart.
    $nombre = fn ($montant) => number_format((float) $montant, 0, ',', ' ');
    $ecartCellule = function (?float $ecart, float $prevu) use ($nombre) {
        if ($ecart === null) {
            return e('–');
        }
        if (abs($ecart) < 0.5) {
            return e('Conforme');
        }
        $signe = $ecart > 0 ? '+' : '−';

        return e($signe.$nombre(abs($ecart))).($prevu > 0 ? '<small>'.e($signe.number_format(abs($ecart) / $prevu * 100, 0, ',', ' ').' %').'</small>' : '');
    };
    $tons = ['success' => 'status-gain', 'info' => 'status-neutral', 'danger' => 'status-loss', 'neutral' => 'status-muted'];
@endphp
<div @class(['bilan', 'is-compact' => $compact])>
    <dl class="bilan-indicateurs">
        <div><dt>Activités réalisées</dt><dd>{{ $bilan->nombreRealisees() }} / {{ $bilan->nombrePrevues() }}</dd><small>{{ $pct($bilan->tauxRealisation()) }}@if ($bilan->nombreEnControle()) · {{ $bilan->nombreEnControle() }} en contrôle DGF @endif</small></div>
        <div><dt>Exécution financière</dt><dd>{{ $pct($bilan->tauxExecution()) }}</dd><small>{{ $fcfa($bilan->realise()) }} sur {{ $fcfa($bilan->prevu()) }}</small></div>
        @php
            $ecartTotal = $bilan->ecart();
            $baseEcart = $bilan->prevuDesRealisees();
        @endphp
        <div><dt>Écart sur les activités réalisées</dt>
            <dd @class(['is-over' => $ecartTotal > 0.5, 'is-under' => $ecartTotal < -0.5])>{{ ! $bilan->nombreRealisees() ? '–' : (abs($ecartTotal) < 0.5 ? 'Conforme' : ($ecartTotal > 0 ? '+' : '−').$fcfa(abs($ecartTotal))) }}</dd>
            <small>{{ $bilan->nombreRealisees() && $baseEcart > 0 && abs($ecartTotal) >= 0.5 ? ($ecartTotal > 0 ? '+' : '−').number_format(abs($ecartTotal) / $baseEcart * 100, 0, ',', ' ').' % du prévu' : 'réalisé face au prévu' }}</small></div>
        <div><dt>Hors programme</dt><dd>{{ $bilan->horsProgramme->count() }}</dd><small>{{ $bilan->horsProgramme->isNotEmpty() ? $fcfa($bilan->horsProgrammeMontant()) : 'aucune activité' }}</small></div>
    </dl>
    <p class="bilan-reference">Prévu : programme réaménagé {{ $bilan->annee }} validé (quitus {{ $bilan->programme->allocation->quitus_reference ?: 'délivré' }})@if ($bilan->budgetiseInitial !== null) · programme budgétisé initial : {{ $fcfa($bilan->budgetiseInitial) }}@endif. Réalisé : justifications validées par la DGF.</p>

    @if ($compact)
        <ul class="bilan-lignes">
            @foreach ($bilan->lignes as $l)
                <li>
                    <span class="bilan-lignes-nom">{{ $l['ligne']->designation ?: $l['ligne']->sous_axe_label }}</span>
                    <span class="status-badge {{ $tons[$l['etat']['ton']] ?? 'status-muted' }}">{{ $l['etat']['libelle'] }}</span>
                    <small>Prévu {{ $fcfa($l['prevu']) }} · réalisé {{ $l['realise'] !== null ? $fcfa($l['realise']) : '–' }}@if ($l['realise'] !== null) · <span @class(['is-over' => $l['ecart'] > 0.5, 'is-under' => $l['ecart'] < -0.5])>{{ $ecart($l['ecart'], $l['prevu']) }}</span>@endif</small>
                </li>
            @endforeach
        </ul>
    @else
        <div class="table-responsive" tabindex="0" role="region" aria-label="Bilan prévu / réalisé : défilement horizontal disponible">
            <table class="market-table bilan-table">
                <thead><tr><th scope="col">Activité</th><th scope="col" class="is-amount">Prévu (FCFA)</th><th scope="col" class="is-amount">Réalisé (FCFA)</th><th scope="col" class="is-amount">Écart (FCFA)</th><th scope="col">État</th></tr></thead>
                <tbody>
                    @foreach ($bilan->lignes as $l)
                        <tr>
                            <td><strong>{{ $l['ligne']->designation ?: $l['ligne']->sous_axe_label }}</strong>
                                <small>{{ $l['ligne']->sous_axe_code }} · prévue {{ $l['ligne']->periode() ?? 'sans date' }}</small>
                                @if ($l['periode'])<small>réalisée {{ $l['periode'] }}</small>@endif</td>
                            <td data-label="Prévu" class="is-amount">{{ $nombre($l['prevu']) }}</td>
                            <td data-label="Réalisé" class="is-amount">{{ $l['realise'] !== null ? $nombre($l['realise']) : '–' }}</td>
                            <td data-label="Écart" @class(['is-amount', 'is-over' => $l['ecart'] > 0.5, 'is-under' => $l['ecart'] !== null && $l['ecart'] < -0.5])>{!! $ecartCellule($l['ecart'], $l['prevu']) !!}</td>
                            <td data-label="État"><span class="status-badge {{ $tons[$l['etat']['ton']] ?? 'status-muted' }}">{{ $l['etat']['libelle'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th scope="row">Total</th><td class="is-amount">{{ $nombre($bilan->prevu()) }}</td><td class="is-amount">{{ $nombre($bilan->realise()) }}</td><td @class(['is-amount', 'is-over' => $ecartTotal > 0.5, 'is-under' => $ecartTotal < -0.5])>{!! $bilan->nombreRealisees() ? $ecartCellule($ecartTotal, $baseEcart) : e('–') !!}</td><td></td></tr></tfoot>
            </table>
        </div>
    @endif

    @if ($bilan->horsProgramme->isNotEmpty())
        <h4 class="bilan-sous-titre">Activités validées hors programme</h4>
        <ul class="bilan-lignes">
            @foreach ($bilan->horsProgramme as $activite)
                <li><span class="bilan-lignes-nom">{{ $activite->designation }}</span><span class="bilan-lignes-montant">{{ $fcfa($activite->montant) }}</span></li>
            @endforeach
        </ul>
    @endif
</div>
