{{-- Grille de pondération, onglet « Propositions » : règles de l'aide à la pondération.
     Variables : $rubriques, $edition, $nombre, $urlIndex. --}}
@use('App\Support\PropositionPonderation')
@php
    $editionPropositions = $edition === 'propositions';
    $sourcesParNature = collect(PropositionPonderation::SOURCES)->groupBy('nature', true);
    $erreursRegles = collect($errors->getMessages())->filter(fn ($m, $cle) => str_starts_with($cle, 'regles'))->flatten();
@endphp
<section class="gp-panel" id="propositions" role="tabpanel" aria-labelledby="onglet-propositions" tabindex="-1">
    @if ($editionPropositions)
        <form method="POST" action="{{ role_route('ponderation.propositions.update') }}" class="gp-propositions-form" data-prop-regles>
            @csrf
            @method('PUT')
            <input type="hidden" name="_form" value="propositions">
    @endif

    <div class="gp-toolbar">
        <p class="gp-toolbar-text">Sur la page de notation d’une fédération, la plateforme propose une note par critère à partir de son dossier. La DSHN garde la décision : ces règles ne servent qu’à la proposition. Une modification s’applique aussitôt, y compris aux campagnes en cours de pondération.</p>
        @if ($editionPropositions)
            <span class="gp-mode">Modification en cours</span>
        @else
            <a href="{{ $urlIndex }}?edition=propositions#propositions" class="btn primary"><x-ui-icon name="edit" /> Modifier les règles</a>
        @endif
    </div>

    @if ($erreursRegles->isNotEmpty())
        <div class="gp-prop-erreurs" role="alert">
            <p><strong>Règles à corriger :</strong></p>
            <ul>@foreach ($erreursRegles as $erreur)<li>{{ $erreur }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="gp-table-wrap">
        <table class="gp-table gp-propositions">
            <caption class="sr-only">Règle de proposition de chaque critère de notation</caption>
            <colgroup>
                <col class="gp-col-num">
                <col>
                <col class="gp-col-points">
                <col class="gp-col-source">
                <col>
            </colgroup>
            <thead>
                <tr>
                    <th scope="col">N°</th>
                    <th scope="col">Critère</th>
                    <th scope="col" class="gp-points">Barème</th>
                    <th scope="col">Source de la proposition</th>
                    <th scope="col">Règle</th>
                </tr>
            </thead>
            @foreach ($rubriques as $i => $rubrique)
                <tbody class="gp-rubrique">
                    <tr class="gp-rubrique-row">
                        <td class="gp-num">{{ $i + 1 }}</td>
                        <th scope="rowgroup" colspan="4" class="gp-rubrique-cell"><span class="gp-rubrique-name">{{ $rubrique->label }}</span></th>
                    </tr>
                    @foreach ($rubrique->criteres as $j => $critere)
                        @php
                            $max = (float) $critere->points_max;
                            $regle = PropositionPonderation::regleComplete($critere->proposition, $max);
                            $initiale = $regle['source'] ?? '';
                            $choisie = old("regles.{$critere->id}.source", $initiale);
                            $source = PropositionPonderation::SOURCES[$choisie] ?? null;
                            $memeSource = $choisie === $initiale;
                            $nom = "regles[{$critere->id}]";
                        @endphp
                        <tr class="gp-critere">
                            <td class="gp-num">{{ $i + 1 }}.{{ $j + 1 }}</td>
                            <td>{{ $critere->label }}</td>
                            <td class="gp-points">{{ $nombre($max) }}</td>
                            <td>
                                @if ($editionPropositions)
                                    <input type="hidden" name="{{ $nom }}[source_initiale]" value="{{ $initiale }}">
                                    <select name="{{ $nom }}[source]" class="form-input gp-prop-source" data-prop-source data-initiale="{{ $initiale }}" aria-label="Source de la proposition pour « {{ $critere->label }} »">
                                        <option value="">Aucune proposition</option>
                                        @foreach (PropositionPonderation::NATURES as $nature => $libelleNature)
                                            <optgroup label="{{ $nature === 'reprise' ? 'Reprise de la campagne précédente' : ($nature === 'calcul' ? 'Calculé à partir du dossier' : 'Indice à apprécier') }}">
                                                @foreach ($sourcesParNature[$nature] ?? [] as $cle => $s)
                                                    <option value="{{ $cle }}" @selected($choisie === $cle)>{{ $s['libelle'] }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                @elseif ($source)
                                    <span class="gp-prop-source-lue"><span class="prop-inline prop-{{ $source['nature'] }}"><span class="prop-chip">{{ $source['nature'] === 'reprise' ? 'Repris' : PropositionPonderation::NATURES[$source['nature']] }}</span></span> {{ $source['libelle'] }}</span>
                                @else
                                    <span class="gp-prop-aucune">Aucune proposition</span>
                                @endif
                            </td>
                            <td>
                                @if ($editionPropositions && $source && $memeSource && in_array($source['mesure'], ['nombre', 'pourcentage', 'niveau'], true))
                                    <div class="gp-prop-params" data-prop-params>
                                        @if ($source['mesure'] === 'niveau')
                                            @foreach ($source['niveaux'] as $niveau => [$libelleNiveau])
                                                <label class="gp-prop-palier">{{ $libelleNiveau }} →
                                                    <input type="number" name="{{ $nom }}[niveaux][{{ $niveau }}]" value="{{ old("regles.{$critere->id}.niveaux.$niveau", $regle['niveaux'][$niveau] ?? '') }}" class="form-input" min="0" max="{{ $max }}" step="0.5" aria-label="Points si « {{ $libelleNiveau }} », pour « {{ $critere->label }} »"> pts
                                                </label>
                                            @endforeach
                                        @else
                                            @php $lignes = array_pad($regle['paliers'], min(6, count($regle['paliers']) + 1), [null, null]); @endphp
                                            @foreach ($lignes as $k => [$seuil, $points])
                                                <span class="gp-prop-palier">
                                                    <input type="number" name="{{ $nom }}[paliers][{{ $k }}][seuil]" value="{{ old("regles.{$critere->id}.paliers.$k.seuil", $seuil !== null ? 0 + $seuil : '') }}" class="form-input" min="0" step="any" aria-label="Seuil du palier {{ $k + 1 }} pour « {{ $critere->label }} »">{{ $source['mesure'] === 'pourcentage' ? ' %' : '' }} et plus →
                                                    <input type="number" name="{{ $nom }}[paliers][{{ $k }}][points]" value="{{ old("regles.{$critere->id}.paliers.$k.points", $points !== null ? 0 + $points : '') }}" class="form-input" min="0" max="{{ $max }}" step="0.5" aria-label="Points du palier {{ $k + 1 }} pour « {{ $critere->label }} »"> pts
                                                </span>
                                            @endforeach
                                        @endif
                                    </div>
                                    <p class="gp-prop-changement" data-prop-changement hidden>Source changée : ses seuils par défaut seront appliqués à l’enregistrement, puis réglables.</p>
                                @elseif ($editionPropositions)
                                    <span class="gp-prop-regle" data-prop-params>{{ $memeSource ? PropositionPonderation::regleLisible($critere->proposition, $max) : 'Seuils par défaut de la source, réglables après l’enregistrement' }}</span>
                                    <p class="gp-prop-changement" data-prop-changement hidden>Source changée : ses seuils par défaut seront appliqués à l’enregistrement, puis réglables.</p>
                                @else
                                    <span class="gp-prop-regle">{{ PropositionPonderation::regleLisible($critere->proposition, $max) }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>

    <div class="gp-prop-aide">
        <p><strong>Comment lire les règles.</strong> Un palier s’applique dès que la valeur atteint son seuil (« 10 et plus → 4 pts ») ; sous le premier palier, la proposition est 0. Une règle proportionnelle multiplie le taux par le barème (71,4 % × 6 = 4,3, arrondi à 4,5). Les notes proposées sont arrondies au demi-point.</p>
        <p><strong>Points-médailles :</strong> chaque médaille compte {{ collect(PropositionPonderation::POIDS_MEDAILLES)->map(fn ($p, $niveau) => $p.' ('.rtrim($niveau, 's').')')->implode(', ') }}, quel que soit le métal.
            <strong>Écart important :</strong> plus d’un tiers du barème du critère entre la note et la proposition ; la DSHN peut alors commenter sa note (facultatif), le commentaire est inscrit au journal d’activité.</p>
    </div>

    @if ($editionPropositions)
            <div class="gp-savebar">
                <p><strong>Règles de proposition</strong><span class="gp-savebar-sep" aria-hidden="true">·</span><span>{{ $erreursRegles->isNotEmpty() ? 'Saisie à corriger' : 'Laissez une ligne vide pour retirer un palier.' }}</span></p>
                <div class="gp-savebar-actions">
                    <a href="{{ $urlIndex }}#propositions" class="btn">Annuler</a>
                    <button type="submit" class="btn primary">Enregistrer les règles</button>
                </div>
            </div>
        </form>
    @endif
</section>
