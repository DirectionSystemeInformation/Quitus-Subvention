{{-- Résumé en lecture seule d'une fiche de renseignement (panneau de la pondération).
     Variables : $fiche (FicheRenseignement). --}}
@use('App\Models\FicheRenseignement', 'Fiche')
@php
    $n = fn (string $chemin) => $fiche->valeur($chemin) === null ? '–' : number_format((float) $fiche->valeur($chemin), 0, ',', ' ');
    $pct = fn ($taux) => $taux !== null ? str_replace('.', ',', $taux).' %' : '–';
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
@endphp
<div class="dossier-resume">
    <dl class="dossier-indicateurs">
        <div><dt>Taux de réalisation</dt><dd>{{ $pct($fiche->tauxRealisation()) }}</dd></div>
        <div><dt>Autofinancement</dt><dd>{{ $pct($fiche->tauxAutofinancement()) }}</dd></div>
        <div><dt>Ressources mobilisées</dt><dd>{{ $fcfa($fiche->montantTotal()) }}</dd></div>
        <div><dt>Médailles</dt><dd>{{ $fiche->totalMedailles() }}</dd></div>
    </dl>

    <h4>Exécution du programme</h4>
    <table class="dossier-table">
        <thead><tr><th scope="col">Activités</th><th scope="col">Nat.</th><th scope="col">Inter.</th></tr></thead>
        <tbody>
            @foreach (Fiche::EXECUTION as $cle => $libelle)
                <tr><th scope="row">{{ \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::after($libelle, 'Activités ')) }}</th><td>{{ $n("execution.$cle.nat") }}</td><td>{{ $n("execution.$cle.inter") }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h4>Financements</h4>
    <p class="dossier-ligne">Subvention {{ $n('financements.subvention') }} · fonds propres {{ $n('financements.fonds_propres') }} · apport des partenaires {{ $n('financements.apport_partenaires') }} FCFA
        @if ($fiche->valeur('financements.nb_partenaires')) · {{ $n('financements.nb_partenaires') }} partenaire{{ $fiche->valeur('financements.nb_partenaires') > 1 ? 's' : '' }}@endif
        @if ($fiche->valeur('financements.partenaires')) ({{ $fiche->valeur('financements.partenaires') }})@endif</p>

    <h4>Performance sportive</h4>
    <table class="dossier-table">
        <thead><tr><th scope="col">Niveau</th><th scope="col">Compét.</th><th scope="col">Or</th><th scope="col">Argent</th><th scope="col">Bronze</th></tr></thead>
        <tbody>
            @foreach (Fiche::NIVEAUX as $niveau => $libelle)
                <tr><th scope="row">{{ $libelle }}</th><td>{{ $n("performance.competitions.$niveau") }}</td>
                    @foreach (array_keys(Fiche::METAUX) as $metal)<td>{{ $n("performance.medailles.$niveau.$metal") }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>

    <h4>Gouvernance</h4>
    <p class="dossier-ligne">
        @foreach (Fiche::INSTANCES as $instance => $libelle){{ $libelle }} : <strong>{{ $n("gouvernance.instances.$instance") }}</strong>@if (! $loop->last) · @endif @endforeach
    </p>
    <p class="dossier-ligne">Formations / stages : {{ $n('gouvernance.formations.hommes') }} H, {{ $n('gouvernance.formations.femmes') }} F · passages de grade : {{ $n('gouvernance.passages_grade.hommes') }} H, {{ $n('gouvernance.passages_grade.femmes') }} F</p>

    @if ($fiche->valeur('contraintes'))
        <h4>Contraintes de réalisation</h4>
        <p class="dossier-texte">{{ $fiche->valeur('contraintes') }}</p>
    @endif
    @if ($fiche->valeur('observations'))
        <h4>Observations</h4>
        <p class="dossier-texte">{{ $fiche->valeur('observations') }}</p>
    @endif
</div>
