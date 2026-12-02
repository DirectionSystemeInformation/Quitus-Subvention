{{-- Tableaux de la fiche de renseignement (modèle DSHN), partagés par le PDF de la fiche
     et par le dossier complet de la fédération. Variables : $f (FicheRenseignement) ;
     $prefixe (facultatif) : numérotation des titres (« 2 » donne 2.1, 2.2...). --}}
@use('App\Models\FicheRenseignement', 'Fiche')
@php
    $v = fn (string $chemin) => $f->valeur($chemin);
    $n = fn (string $chemin) => $v($chemin) === null ? '' : number_format((float) $v($chemin), 0, ',', ' ');
    $pct = fn ($taux) => $taux !== null ? str_replace('.', ',', $taux).' %' : '';
    $num = fn (int $i) => isset($prefixe) ? $prefixe.'.'.$i : $i.'.';
@endphp
    <h2>{{ $num(1) }} Exécution des programmes d’activités</h2>
    <table class="grille">
        <tr>
            @foreach (Fiche::EXECUTION as $libelle)<th colspan="2">{{ $libelle }}</th>@endforeach
            <th rowspan="2">Taux de réalisation</th>
        </tr>
        <tr>@foreach (Fiche::EXECUTION as $libelle)<th>Nat</th><th>Inter</th>@endforeach</tr>
        <tr>
            @foreach (array_keys(Fiche::EXECUTION) as $cle)<td class="valeur">{{ $n("execution.$cle.nat") }}</td><td class="valeur">{{ $n("execution.$cle.inter") }}</td>@endforeach
            <td class="valeur">{{ $pct($f->tauxRealisation()) }}</td>
        </tr>
    </table>

    <h2>{{ $num(2) }} Financements</h2>
    <table class="grille">
        <tr>
            <th rowspan="2">Subvention</th>
            <th colspan="2">Ressources financières mobilisées</th>
            <th rowspan="2">Montant total</th>
            <th rowspan="2">Nombre de partenaires</th>
            <th rowspan="2">Taux d’autofinancement</th>
        </tr>
        <tr><th>Fonds propres</th><th>Apport partenaires</th></tr>
        <tr>
            <td class="valeur">{{ $n('financements.subvention') }}</td>
            <td class="valeur">{{ $n('financements.fonds_propres') }}</td>
            <td class="valeur">{{ $n('financements.apport_partenaires') }}</td>
            <td class="valeur">{{ $f->montantTotal() > 0 ? number_format($f->montantTotal(), 0, ',', ' ') : '' }}</td>
            <td class="valeur">{{ $n('financements.nb_partenaires') }}@if ($v('financements.partenaires'))<br><small>{{ $v('financements.partenaires') }}</small>@endif</td>
            <td class="valeur">{{ $pct($f->tauxAutofinancement()) }}</td>
        </tr>
    </table>

    <h2>{{ $num(3) }} Performance sportive</h2>
    <table class="grille genre">
        <tr><td colspan="24" class="titre-ligne">Nombre de compétitions</td></tr>
        <tr>@foreach (Fiche::NIVEAUX as $libelle)<th colspan="6">{{ mb_strtoupper($libelle) }}</th>@endforeach</tr>
        <tr>@foreach (array_keys(Fiche::NIVEAUX) as $niveau)<td colspan="6" class="valeur">{{ $n("performance.competitions.$niveau") }}</td>@endforeach</tr>
        <tr><td colspan="24" class="titre-ligne">Nombre de médailles obtenues</td></tr>
        <tr>@foreach (Fiche::NIVEAUX as $niveau => $l)@foreach (Fiche::METAUX as $metal)<th colspan="2">{{ $metal }}</th>@endforeach @endforeach</tr>
        <tr>@foreach (array_keys(Fiche::NIVEAUX) as $niveau)@foreach (array_keys(Fiche::METAUX) as $metal)<td colspan="2" class="valeur">{{ $n("performance.medailles.$niveau.$metal") }}</td>@endforeach @endforeach</tr>
        <tr><td colspan="24" class="titre-ligne">Nombre de médaillés par genre</td></tr>
        <tr>@foreach (Fiche::NIVEAUX as $niveau => $l)@foreach (Fiche::METAUX as $metal)<th>G</th><th>F</th>@endforeach @endforeach</tr>
        <tr>@foreach (array_keys(Fiche::NIVEAUX) as $niveau)@foreach (array_keys(Fiche::METAUX) as $metal)<td class="valeur">{{ $n("performance.medailles_genre.$niveau.$metal.g") }}</td><td class="valeur">{{ $n("performance.medailles_genre.$niveau.$metal.f") }}</td>@endforeach @endforeach</tr>
        <tr><td colspan="24" style="text-align: left; font-weight: bold;">T = {{ $f->totalMedailles() }} médaille{{ $f->totalMedailles() > 1 ? 's' : '' }}</td></tr>
    </table>

    <h2>{{ $num(4) }} Gouvernance</h2>
    <table class="grille">
        <tr><th colspan="4">Nombre d’instances</th><th colspan="4">Renforcement de capacités</th></tr>
        <tr>
            @foreach (Fiche::INSTANCES as $libelle)<th rowspan="2">{{ $libelle }}</th>@endforeach
            <th colspan="2">Formations / stages = {{ (int) $v('gouvernance.formations.hommes') + (int) $v('gouvernance.formations.femmes') }}</th>
            <th colspan="2">Passages de grade = {{ (int) $v('gouvernance.passages_grade.hommes') + (int) $v('gouvernance.passages_grade.femmes') }}</th>
        </tr>
        <tr><th>Hommes</th><th>Femmes</th><th>Hommes</th><th>Femmes</th></tr>
        <tr>
            @foreach (array_keys(Fiche::INSTANCES) as $instance)<td class="valeur">{{ $n("gouvernance.instances.$instance") }}</td>@endforeach
            <td class="valeur">{{ $n('gouvernance.formations.hommes') }}</td><td class="valeur">{{ $n('gouvernance.formations.femmes') }}</td>
            <td class="valeur">{{ $n('gouvernance.passages_grade.hommes') }}</td><td class="valeur">{{ $n('gouvernance.passages_grade.femmes') }}</td>
        </tr>
    </table>

    <h2>Contraintes de réalisation :</h2>
    <div class="texte">{{ $v('contraintes') }}</div>
    <h2>Observations :</h2>
    <div class="texte">{{ $v('observations') }}</div>
