{{-- Historique d'un dossier (activité, document...) tiré du journal d'activité : qui a fait quoi, et quand.
     Une fédération voit le service à l'origine de l'action (DGF, DSHN...) plutôt que le nom de l'agent. --}}
@props(['sujet', 'limite' => 15])
@php
    $entrees = \App\Models\ActivityLog::historique($sujet, $limite);
    $lecteur = auth()->user();
    $auteur = function ($log) use ($lecteur) {
        if (! $log->causer_id) {
            return 'Plateforme';
        }
        if ($lecteur->isFederation() && $log->causer_id !== $lecteur->id) {
            return $log->causer ? \App\Support\PlatformNavigation::roleLabel($log->causer) : 'Un agent';
        }

        return $log->causer_id === $lecteur->id ? 'Vous' : ($log->causer_name ?? 'Un agent');
    };
@endphp
<section {{ $attributes->class(['platform-panel', 'historique-dossier']) }} aria-labelledby="historique-{{ $sujet->getKey() }}">
    <h2 id="historique-{{ $sujet->getKey() }}">Historique</h2>
    @if ($entrees->isEmpty())
        <p class="historique-vide">Aucune action enregistrée pour le moment.</p>
    @else
        <ol>
            @foreach ($entrees as $log)
                <li class="is-{{ $log->action }}">
                    <time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('d/m/Y à H:i') }}</time>
                    <p><strong>{{ $auteur($log) }}</strong> {{ $log->description }}</p>
                    @if (! empty($log->details['modifications']))
                        <ul class="historique-modifs">
                            @foreach ($log->details['modifications'] as $champ => $v)
                                <li>{{ $champ }} : <del>{{ \App\Models\ActivityLog::valeurLisible($champ, $v['avant'] ?? null) }}</del> → <ins>{{ \App\Models\ActivityLog::valeurLisible($champ, $v['apres'] ?? null) }}</ins></li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</section>
