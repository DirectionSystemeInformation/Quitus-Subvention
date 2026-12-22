{{-- Fiche de renseignement (évaluation annuelle d'exécution), partagée par la fédération et la DSHN.
     Variables : $fiche (FicheRenseignement), $reperes (FicheSaisie::reperes), $lecture (bool).
     Les zones [data-alerte] reçoivent les contrôles de cohérence calculés pendant la saisie (fiche-renseignement.js). --}}
@use('App\Models\FicheRenseignement', 'Fiche')
@php
    $v = fn (string $chemin) => old('donnees.'.$chemin, $fiche->valeur($chemin));
    $nom = fn (string $chemin) => 'donnees['.str_replace('.', '][', $chemin).']';
    $id = fn (string $chemin) => 'f-'.str_replace(['.', '_'], '-', $chemin);
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $nombre = function (string $chemin, string $libelle) use ($v, $nom, $id, $lecture, $errors) {
        $erreur = $errors->first('donnees.'.$chemin);

        return '<input id="'.e($id($chemin)).'" type="number" min="0" step="1" inputmode="numeric" class="form-input fiche-num'.($erreur ? ' is-invalid' : '').'"'
            .' name="'.e($nom($chemin)).'" value="'.e($v($chemin)).'" data-k="'.e($chemin).'" aria-label="'.e($libelle).'"'
            .($erreur ? ' aria-invalid="true" title="'.e($erreur).'"' : '').($lecture ? ' disabled' : '').' placeholder="–">';
    };
    $montant = function (string $chemin, string $libelle) use ($v, $nom, $id, $lecture, $errors) {
        $erreur = $errors->first('donnees.'.$chemin);

        return '<div class="input-money"><input id="'.e($id($chemin)).'" type="text" inputmode="numeric" class="form-input js-money-input fiche-num'.($erreur ? ' is-invalid' : '').'"'
            .' name="'.e($nom($chemin)).'" value="'.e($v($chemin)).'" data-k="'.e($chemin).'" aria-label="'.e($libelle).'"'
            .($lecture ? ' disabled' : '').' placeholder="–"><span class="input-money-suffix" aria-hidden="true">FCFA</span></div>';
    };
    $zeros = fn (string $rubrique) => $lecture ? '' : '<button type="button" class="fiche-zeros" data-zeros="'.$rubrique.'">Mettre 0 dans les cases vides de cette rubrique</button>';
@endphp

@if ($errors->has('donnees.*'))
    <div class="notice notice-error" role="alert">Quelques montants sont à corriger : {{ collect($errors->get('donnees.*'))->flatten()->unique()->take(3)->join(' ') }}</div>
@endif

{{-- 01 · Exécution des programmes d'activités --}}
<x-form-section id="fiche-execution" data-rubrique="execution" step="01" title="Exécution des programmes d’activités" description="Nombre d’activités nationales et internationales de l’année.">
    @if ($reperes['activites_programme'] !== null)
        <p class="fiche-repere">Sur la plateforme : <strong>{{ $reperes['activites_programme'] }}</strong> {{ $reperes['activites_programme'] > 1 ? 'activités' : 'activité' }} au programme réaménagé {{ $fiche->annee }}, dont <strong>{{ $reperes['activites_validees'] }}</strong> {{ $reperes['activites_validees'] > 1 ? 'validées' : 'validée' }} par la DGF.</p>
    @endif
    <div class="table-responsive">
        <table class="fiche-table" data-no-cartes>
            <thead><tr><th scope="col">Activités</th><th scope="col">Nationales</th><th scope="col">Internationales</th><th scope="col">Total</th></tr></thead>
            <tbody>
                @foreach (Fiche::EXECUTION as $cle => $libelle)
                    <tr>
                        <th scope="row">{{ $libelle }}</th>
                        <td>{!! $nombre("execution.$cle.nat", $libelle.' : nationales') !!}</td>
                        <td>{!! $nombre("execution.$cle.inter", $libelle.' : internationales') !!}</td>
                        <td class="fiche-total" data-somme="execution.{{ $cle }}.nat execution.{{ $cle }}.inter">{{ 0 + $fiche->totalExecution($cle) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><th scope="row" colspan="3">Taux de réalisation <small>(activités programmées et réalisées / activités programmées)</small></th>
                    <td class="fiche-total is-key" data-taux="execution.realisees.nat execution.realisees.inter / execution.programmees.nat execution.programmees.inter">{{ $fiche->tauxRealisation() !== null ? str_replace('.', ',', $fiche->tauxRealisation()).' %' : '-' }}</td></tr>
            </tfoot>
        </table>
    </div>
    <div class="fiche-alertes" data-alerte="execution" aria-live="polite"></div>
    {!! $zeros('execution') !!}
</x-form-section>

{{-- 02 · Financements --}}
<x-form-section id="fiche-financements" data-rubrique="financements" step="02" title="Financements" description="Subvention de l’État et ressources mobilisées par la fédération.">
    <div class="fiche-grid">
        <div class="form-group">
            <label class="form-label" for="{{ $id('financements.subvention') }}">Subvention</label>
            {!! $montant('financements.subvention', 'Subvention') !!}
            @if ($reperes['subvention'] !== null)
                <p class="creation-hint">Subvention accordée sur la plateforme : {{ $fcfa($reperes['subvention']) }}.
                    @unless ($lecture)<button type="button" class="fiche-reprendre" data-reprendre="financements.subvention" data-valeur="{{ (int) $reperes['subvention'] }}">Reprendre ce montant</button>@endunless
                </p>
            @endif
        </div>
        <div class="form-group">
            <label class="form-label" for="{{ $id('financements.fonds_propres') }}">Fonds propres</label>
            {!! $montant('financements.fonds_propres', 'Fonds propres') !!}
        </div>
        <div class="form-group">
            <label class="form-label" for="{{ $id('financements.apport_partenaires') }}">Apport des partenaires</label>
            {!! $montant('financements.apport_partenaires', 'Apport des partenaires') !!}
        </div>
        <div class="form-group">
            <label class="form-label" for="{{ $id('financements.nb_partenaires') }}">Nombre de partenaires</label>
            {!! $nombre('financements.nb_partenaires', 'Nombre de partenaires') !!}
        </div>
        <div class="form-group fiche-wide">
            <label class="form-label" for="{{ $id('financements.partenaires') }}">Partenaires <span class="optional">Facultatif</span></label>
            <input id="{{ $id('financements.partenaires') }}" type="text" class="form-input" name="{{ $nom('financements.partenaires') }}" value="{{ $v('financements.partenaires') }}" maxlength="500" placeholder="Ex. SONABY, SODIBO, ONASER, CNOSB" @disabled($lecture)>
        </div>
    </div>
    <dl class="fiche-resultats">
        <div><dt>Montant total</dt><dd data-somme="financements.subvention financements.fonds_propres financements.apport_partenaires" data-fcfa>{{ $fcfa($fiche->montantTotal()) }}</dd></div>
        <div><dt>Taux d’autofinancement</dt><dd data-taux="financements.fonds_propres financements.apport_partenaires / financements.subvention financements.fonds_propres financements.apport_partenaires">{{ $fiche->tauxAutofinancement() !== null ? str_replace('.', ',', $fiche->tauxAutofinancement()).' %' : '-' }}</dd></div>
    </dl>
    <div class="fiche-alertes" data-alerte="financements" data-subvention-plateforme="{{ $reperes['subvention'] !== null ? (int) $reperes['subvention'] : '' }}" aria-live="polite"></div>
    {!! $zeros('financements') !!}
</x-form-section>

{{-- 03 · Performance sportive --}}
<x-form-section id="fiche-performance" data-rubrique="performance" step="03" title="Performance sportive" description="Compétitions disputées et médailles obtenues, par niveau.">
    <h3 class="fiche-sous-titre">Nombre de compétitions</h3>
    <div class="fiche-grid is-4">
        @foreach (Fiche::NIVEAUX as $niveau => $libelle)
            <div class="form-group"><label class="form-label" for="{{ $id("performance.competitions.$niveau") }}">{{ $libelle }}</label>{!! $nombre("performance.competitions.$niveau", 'Compétitions '.mb_strtolower($libelle)) !!}</div>
        @endforeach
    </div>

    <h3 class="fiche-sous-titre">Nombre de médailles obtenues</h3>
    <div class="table-responsive">
        <table class="fiche-table" data-no-cartes>
            <thead><tr><th scope="col">Niveau</th>@foreach (Fiche::METAUX as $libelle)<th scope="col">{{ $libelle }}</th>@endforeach<th scope="col">Total</th></tr></thead>
            <tbody>
                @foreach (Fiche::NIVEAUX as $niveau => $libelleNiveau)
                    <tr>
                        <th scope="row">{{ $libelleNiveau }}</th>
                        @foreach (Fiche::METAUX as $metal => $libelleMetal)
                            <td>{!! $nombre("performance.medailles.$niveau.$metal", "Médailles $libelleMetal, compétitions ".mb_strtolower($libelleNiveau)) !!}</td>
                        @endforeach
                        <td class="fiche-total" data-somme="@foreach (Fiche::METAUX as $metal => $l)performance.medailles.{{ $niveau }}.{{ $metal }} @endforeach"></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row">Total</th>
                    @foreach (Fiche::METAUX as $metal => $l)
                        <td class="fiche-total" data-somme="@foreach (Fiche::NIVEAUX as $niveau => $n)performance.medailles.{{ $niveau }}.{{ $metal }} @endforeach">{{ $fiche->totalMedailles($metal) }}</td>
                    @endforeach
                    <td class="fiche-total is-key" data-somme="@foreach (Fiche::NIVEAUX as $niveau => $n)@foreach (Fiche::METAUX as $metal => $l)performance.medailles.{{ $niveau }}.{{ $metal }} @endforeach @endforeach">{{ $fiche->totalMedailles() }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <h3 class="fiche-sous-titre">Nombre de médaillés par genre</h3>
    <div class="table-responsive">
        <table class="fiche-table is-genre" data-no-cartes>
            <thead>
                <tr><th scope="col" rowspan="2">Niveau</th>@foreach (Fiche::METAUX as $libelle)<th scope="colgroup" colspan="2">{{ $libelle }}</th>@endforeach</tr>
                <tr>@foreach (Fiche::METAUX as $libelle)<th scope="col">G</th><th scope="col">F</th>@endforeach</tr>
            </thead>
            <tbody>
                @foreach (Fiche::NIVEAUX as $niveau => $libelleNiveau)
                    <tr>
                        <th scope="row">{{ $libelleNiveau }}</th>
                        @foreach (Fiche::METAUX as $metal => $libelleMetal)
                            <td>{!! $nombre("performance.medailles_genre.$niveau.$metal.g", "$libelleMetal, garçons, ".mb_strtolower($libelleNiveau)) !!}</td>
                            <td>{!! $nombre("performance.medailles_genre.$niveau.$metal.f", "$libelleMetal, filles, ".mb_strtolower($libelleNiveau)) !!}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row">Total</th>
                    <td colspan="6" class="fiche-total is-key">
                        G : <span data-somme="@foreach (Fiche::NIVEAUX as $niveau => $n)@foreach (Fiche::METAUX as $metal => $l)performance.medailles_genre.{{ $niveau }}.{{ $metal }}.g @endforeach @endforeach"></span>
                        · F : <span data-somme="@foreach (Fiche::NIVEAUX as $niveau => $n)@foreach (Fiche::METAUX as $metal => $l)performance.medailles_genre.{{ $niveau }}.{{ $metal }}.f @endforeach @endforeach"></span>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
    <div class="fiche-alertes" data-alerte="performance" aria-live="polite"></div>
    {!! $zeros('performance') !!}
</x-form-section>

{{-- 04 · Gouvernance --}}
<x-form-section id="fiche-gouvernance" data-rubrique="gouvernance" step="04" title="Gouvernance" description="Réunions des instances et renforcement des capacités.">
    <h3 class="fiche-sous-titre">Nombre d’instances tenues</h3>
    <div class="fiche-grid is-4">
        @foreach (Fiche::INSTANCES as $instance => $libelle)
            <div class="form-group"><label class="form-label" for="{{ $id("gouvernance.instances.$instance") }}">{{ $libelle }}</label>{!! $nombre("gouvernance.instances.$instance", $libelle) !!}</div>
        @endforeach
    </div>
    <h3 class="fiche-sous-titre">Renforcement des capacités</h3>
    <div class="table-responsive">
        <table class="fiche-table" data-no-cartes>
            <thead><tr><th scope="col">Action</th><th scope="col">Hommes</th><th scope="col">Femmes</th><th scope="col">Total</th></tr></thead>
            <tbody>
                @foreach (['formations' => 'Formations / stages', 'passages_grade' => 'Passages de grade'] as $groupe => $libelle)
                    <tr>
                        <th scope="row">{{ $libelle }}</th>
                        <td>{!! $nombre("gouvernance.$groupe.hommes", $libelle.' : hommes') !!}</td>
                        <td>{!! $nombre("gouvernance.$groupe.femmes", $libelle.' : femmes') !!}</td>
                        <td class="fiche-total" data-somme="gouvernance.{{ $groupe }}.hommes gouvernance.{{ $groupe }}.femmes"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {!! $zeros('gouvernance') !!}
</x-form-section>

{{-- 05 · Contraintes et observations --}}
<x-form-section id="fiche-contraintes" data-rubrique="contraintes" step="05" title="Contraintes et observations" description="Ce qui a freiné l’exécution du programme, et vos propositions.">
    <div class="form-group">
        <label class="form-label" for="{{ $id('contraintes') }}">Contraintes de réalisation</label>
        <textarea id="{{ $id('contraintes') }}" name="{{ $nom('contraintes') }}" class="form-textarea" rows="4" maxlength="3000" data-t="contraintes" placeholder="Ex. insuffisance de ressources financières, retard dans la mobilisation des financements, manque d’infrastructures…" @disabled($lecture)>{{ $v('contraintes') }}</textarea>
    </div>
    <div class="form-group">
        <label class="form-label" for="{{ $id('observations') }}">Observations</label>
        <textarea id="{{ $id('observations') }}" name="{{ $nom('observations') }}" class="form-textarea" rows="4" maxlength="3000" data-t="observations" placeholder="Ex. propositions, points forts de l’année, besoins prioritaires…" @disabled($lecture)>{{ $v('observations') }}</textarea>
    </div>
</x-form-section>
