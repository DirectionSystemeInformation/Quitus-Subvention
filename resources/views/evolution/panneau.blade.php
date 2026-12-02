{{-- Panneau « Historique » chargé à la demande depuis la campagne. Variables : $campaign, $allocation, $evolution. --}}
<div class="evolution-panneau-tete">
    <div>
        <p class="platform-eyebrow">Évolution sur {{ $evolution['lignes']->count() }} campagne{{ $evolution['lignes']->count() > 1 ? 's' : '' }}</p>
        <h2 id="evolutionDialogTitre">{{ $allocation->federation->federation_name }}</h2>
    </div>
    <button type="button" class="evolution-fermer" data-evolution-fermer aria-label="Fermer l’historique">×</button>
</div>
@include('evolution.bloc', ['evolution' => $evolution])
<p class="evolution-liens"><a href="{{ route('campagnes.dossier.pdf', [$campaign, $allocation]) }}"><x-ui-icon name="download" /> Dossier complet {{ $campaign->annee_n1 }} (PDF)</a></p>
