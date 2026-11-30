{{-- Panneau latéral de la fiche : indicateurs en direct et rubriques (complète, en cours, vide).
     Variables : $fiche. Les valeurs sont recalculées par fiche-renseignement.js. --}}
@use('App\Models\FicheRenseignement', 'Fiche')
@php
    $medailles = collect(array_keys(Fiche::NIVEAUX))->flatMap(fn ($n) => collect(array_keys(Fiche::METAUX))->map(fn ($m) => "performance.medailles.$n.$m"))->join(' ');
    $pct = fn ($taux) => $taux !== null ? str_replace('.', ',', $taux).' %' : '-';
    $rubriques = ['execution' => 'Exécution du programme', 'financements' => 'Financements', 'performance' => 'Performance sportive', 'gouvernance' => 'Gouvernance', 'contraintes' => 'Contraintes et observations'];
@endphp
<div class="fiche-synthese">
    <p class="fiche-aside-label">Synthèse {{ $fiche->annee }}</p>
    <dl class="fiche-indicateurs">
        <div class="is-large"><dt>Ressources mobilisées</dt><dd data-somme="financements.subvention financements.fonds_propres financements.apport_partenaires" data-fcfa>{{ number_format($fiche->montantTotal(), 0, ',', ' ') }} FCFA</dd></div>
        <div><dt>Taux de réalisation</dt><dd data-taux="execution.realisees.nat execution.realisees.inter / execution.programmees.nat execution.programmees.inter">{{ $pct($fiche->tauxRealisation()) }}</dd></div>
        <div><dt>Autofinancement</dt><dd data-taux="financements.fonds_propres financements.apport_partenaires / financements.subvention financements.fonds_propres financements.apport_partenaires">{{ $pct($fiche->tauxAutofinancement()) }}</dd></div>
        <div class="is-large"><dt>Médailles</dt><dd data-somme="{{ $medailles }}">{{ $fiche->totalMedailles() }}</dd></div>
    </dl>

    <p class="fiche-aside-label">Rubriques <span class="fiche-progression" data-progression></span></p>
    <ol class="fiche-nav">
        @foreach ($rubriques as $cle => $libelle)
            <li><a href="#fiche-{{ $cle }}" data-nav="{{ $cle }}"><span class="fiche-nav-etat" aria-hidden="true"></span><span class="fiche-nav-texte">{{ $libelle }}</span><span class="sr-only" data-nav-etat></span></a></li>
        @endforeach
    </ol>
</div>
