{{-- Dossier complet d'une fédération pour une campagne : pièce d'archive et support du comité
     d'arbitrage. Fiche de renseignement N-1, rapport d'activité N-1, bilan prévu / réalisé N-1,
     programmes N, pondération (notes, propositions de la plateforme, commentaires), répartition et quitus. --}}
@use('App\Support\PropositionPonderation')
@php
    $annee = (int) $campaign->annee_n1;
    $fcfa = fn ($montant) => $montant !== null ? number_format((float) $montant, 0, ',', ' ').' FCFA' : '-';
    $nb = fn ($n) => $n === null || $n === '' ? '-' : PropositionPonderation::nb((float) $n);
    $statuts = ['brouillon' => 'Brouillon', 'soumis' => 'Transmis, à examiner', 'valide' => 'Validé', 'rejete' => 'Renvoyé pour correction'];
    $statut = fn ($doc) => $doc ? ($statuts[$doc->status] ?? $doc->status) : 'Non transmis';
    $categorie = $allocation->score_total > 0 && $allocation->categorie_ajustee && $allocation->categorie_ajustee !== 'NON_CLASSEE' ? $allocation->categorie_ajustee : 'Non classée';
    $scores = $allocation->criteres_scores ?? [];
    $propositions = $allocation->criteres_propositions ?? [];
    $commentaires = $allocation->criteres_commentaires ?? [];
    $pondere = collect($scores)->filter(fn ($s) => $s !== null && $s !== '')->isNotEmpty();
    $sections = array_values(array_filter([
        'Synthèse du dossier',
        'Fiche de renseignement '.($annee - 1),
        'Rapport d’activité '.($annee - 1),
        'Prévu / réalisé '.($annee - 1),
        'Programmes d’activités '.$annee,
        'Pondération',
        'Évolution sur les dernières campagnes',
    ]));
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Dossier de subvention {{ $annee }} : {{ $federation->federation_name }}</title>
    <style>
        @page { margin: 1.2cm 1.3cm 1.5cm; }
        body { font-family: Helvetica, Arial, sans-serif; color: #111; font-size: 9.5pt; line-height: 1.35; }
        table.entete { width: 100%; border-collapse: collapse; font-family: 'Times New Roman', Times, serif; }
        table.entete td { vertical-align: top; padding: 0; font-weight: bold; font-size: 9.5pt; }
        .ministere { width: 58%; text-align: center; }
        .ministere .sep { font-weight: normal; letter-spacing: 1px; line-height: 1; margin: 1px 0 2px; }
        .etat { text-align: center; }
        .etat .devise { display: block; margin-top: 2px; font-size: 9pt; font-style: italic; }
        .ruban { height: 5px; margin: 10px 0 0; background: #ef2b2d; border-bottom: 5px solid #009e49; }

        .titre { margin: 18px 0 2px; text-align: center; font-size: 16pt; font-weight: bold; color: #00602f; }
        .sous-titre { margin: 0 0 4px; text-align: center; font-size: 12pt; font-weight: bold; text-transform: uppercase; }
        .meta { margin: 0 0 12px; text-align: center; font-size: 9pt; color: #444; }
        h1 { margin: 0 0 8px; padding: 6px 9px; background: #00602f; color: #fff; font-size: 12pt; }
        h2 { margin: 12px 0 5px; font-size: 10.5pt; color: #00602f; }
        p { margin: 0 0 6px; }
        .saut { page-break-before: always; }
        .vide { padding: 8px 10px; border: 1px dashed #999; color: #555; font-style: italic; }
        .note { color: #555; font-size: 8.5pt; }

        table.donnees { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.donnees th, table.donnees td { border: 1px solid #bbb; padding: 4px 5px; vertical-align: top; font-size: 8.8pt; }
        table.donnees th { background: #eef4f0; text-align: left; font-weight: bold; }
        table.donnees td.nombre, table.donnees th.nombre { text-align: right; white-space: nowrap; }
        table.donnees tr.groupe td { background: #f3f3f3; font-weight: bold; }
        table.donnees tr.total td { background: #e6f0ea; font-weight: bold; }
        table.cles th { width: 36%; }
        table.compacte th, table.compacte td { padding: 2.5px 5px; font-size: 8.2pt; line-height: 1.25; }
        .ecart { color: #8a5300; font-weight: bold; }
        .sommaire { margin: 4px 0 14px; padding: 8px 12px 8px 26px; border: 1px solid #cfdcd4; background: #f6faf7; }
        .sommaire li { margin: 2px 0; }

        /* Tableaux de la fiche de renseignement (fragment partagé) */
        table.grille { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.grille th, table.grille td { border: 1px solid #000; padding: 3px 3px; text-align: center; vertical-align: middle; font-size: 8.3pt; }
        table.grille th { font-weight: bold; background: #f0f0f0; }
        table.grille td.valeur { height: 15px; font-size: 8.8pt; }
        table.grille .titre-ligne { background: #e2e2e2; font-weight: bold; text-transform: uppercase; }
        table.genre th, table.genre td { padding: 3px 1px; font-size: 7.3pt; }
        .texte { margin: 0 0 2px; min-height: 20px; padding: 5px 7px; border: 1px solid #000; white-space: pre-line; font-size: 8.8pt; }

        .pied { position: fixed; bottom: -1cm; left: 0; right: 0; font-size: 7.5pt; color: #555; border-top: 1px solid #ccc; padding-top: 3px; }
        .pied .droite { float: right; }
        .pied .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="pied">
        <span>Dossier de subvention {{ $annee }} · {{ $federation->federation_name }} · édité le {{ now()->format('d/m/Y à H:i') }}{{ $auteur ? ' par '.$auteur->name : '' }}</span>
        <span class="droite">Plateforme Quitus · page <span class="page"></span></span>
    </div>

    <table class="entete">
        <tr>
            <td class="ministere">
                MINISTERE DES SPORTS,<br>DE LA JEUNESSE ET DE L’EMPLOI
                <div class="sep">------------------</div>
                SECRETARIAT GENERAL
                <div class="sep">------------------</div>
                DIRECTION GENERALE DES SPORTS<br>ET DES LOISIRS
                <div class="sep">------------------</div>
                DIRECTION DU SPORT DE HAUT NIVEAU
            </td>
            <td class="etat">BURKINA FASO<span class="devise">La Patrie ou la Mort, nous Vaincrons</span></td>
        </tr>
    </table>
    <div class="ruban"></div>

    <p class="titre">Dossier de subvention · Campagne {{ $annee }}</p>
    <p class="sous-titre">{{ $federation->federation_name }}</p>
    <p class="meta">Arrêté n° {{ $federation->arrete_numero ?: 'non renseigné' }}{{ $federation->arrete_date ? ' du '.$federation->arrete_date->format('d/m/Y') : '' }} · Rapports d’activité {{ $annee - 1 }} · Programmes budgétisés {{ $annee }}</p>

    <ol class="sommaire">
        @foreach ($sections as $section)<li>{{ $section }}</li>@endforeach
    </ol>

    {{-- 1. Synthèse --}}
    <h1>1. Synthèse du dossier</h1>
    <table class="donnees cles">
        <tr><th>Étape de la campagne</th><td>{{ $campaign->statut === 'termine' ? 'Campagne clôturée' : 'Étape '.$campaign->etape.' · '.$campaign->etapeLabel() }}</td></tr>
        <tr><th>Score de pondération</th><td>{{ $pondere ? $nb($allocation->score_total).' / '.$nb($pointsMax).' points · catégorie '.$categorie : 'Pondération non commencée' }}</td></tr>
        <tr><th>Montant proposé</th><td>{{ $fcfa($allocation->montant_propose) }}</td></tr>
        <tr><th>Montant arbitré</th><td>{{ $fcfa($allocation->montant_arbitre) }}</td></tr>
        <tr><th>Montant final</th><td>{{ $fcfa($allocation->montant_final) }}</td></tr>
        <tr><th>Quitus</th><td>{{ $allocation->quitus_delivered_at ? 'Délivré le '.$allocation->quitus_delivered_at->format('d/m/Y').($allocation->quitus_reference ? ' · référence '.$allocation->quitus_reference : '').($allocation->delai_justification_jours !== null ? ' · justificatifs '.$allocation->delai_justification_jours.' jours après la fin de chaque activité' : '') : 'Non délivré' }}</td></tr>
    </table>
    <h2>Pièces du dossier</h2>
    <table class="donnees">
        <tr><th>Pièce</th><th>Statut</th><th class="nombre">Lignes</th><th class="nombre">Montant</th></tr>
        <tr><td>Fiche de renseignement {{ $annee - 1 }}</td><td>{{ $fiche ? $fiche->libelleStatut() : 'Non transmise' }}</td><td class="nombre">-</td><td class="nombre">-</td></tr>
        @foreach (['Rapport d’activité '.($annee - 1) => $rapport, 'Programme budgétisé '.$annee => $programme, 'Programme réaménagé '.$annee => $reamenage] as $libelle => $doc)
            <tr><td>{{ $libelle }}</td><td>{{ $statut($doc) }}</td><td class="nombre">{{ $doc ? $doc->budgetLines->count() : '-' }}</td><td class="nombre">{{ $doc ? $fcfa($doc->budgetLines->sum('montant')) : '-' }}</td></tr>
        @endforeach
    </table>

    {{-- 2. Fiche de renseignement --}}
    <div class="saut"></div>
    <h1>2. Fiche de renseignement {{ $annee - 1 }}</h1>
    @if ($fiche)
        <p class="note">{{ $fiche->phraseStatut() }}</p>
        @include('pdf.partials.fiche-tableaux', ['f' => $fiche, 'prefixe' => '2'])
    @else
        <p class="vide">Aucune fiche de renseignement {{ $annee - 1 }} transmise par la fédération.</p>
    @endif

    {{-- 3. Rapport d'activité et 5. programmes : lignes par sous-axe --}}
    @php
        $lignesParSousAxe = function ($doc) use ($fcfa) {
            return $doc->budgetLines->groupBy(fn ($l) => $l->sous_axe_code.' · '.$l->sous_axe_label);
        };
    @endphp
    <div class="saut"></div>
    <h1>3. Rapport d’activité {{ $annee - 1 }}</h1>
    @if ($rapport)
        <p class="note">Statut : {{ $statut($rapport) }}. Activités validées par la DGF et rattachées au rapport.</p>
        <table class="donnees">
            <tr><th>Activité</th><th class="nombre">Montant</th><th>Période</th><th>Observations</th></tr>
            @foreach ($lignesParSousAxe($rapport) as $sousAxe => $lignes)
                <tr class="groupe"><td colspan="4">{{ $sousAxe }}</td></tr>
                @foreach ($lignes as $ligne)
                    <tr><td>{{ $ligne->designation ?: 'Non renseignée' }}</td><td class="nombre">{{ $fcfa($ligne->montant) }}</td><td>{{ $ligne->periode() ?? '-' }}</td><td>{{ $ligne->observations ?: '' }}</td></tr>
                @endforeach
            @endforeach
            <tr class="total"><td>Total</td><td class="nombre">{{ $fcfa($rapport->budgetLines->sum('montant')) }}</td><td colspan="2"></td></tr>
        </table>
    @else
        <p class="vide">Aucun rapport d’activité {{ $annee - 1 }} transmis : fédération entrée sans quitus {{ $annee - 1 }}.</p>
    @endif

    {{-- 4. Prévu / réalisé --}}
    <h1>4. Prévu / réalisé {{ $annee - 1 }}</h1>
    @if ($bilan)
        <table class="donnees cles">
            <tr><th>Activités prévues (programme réaménagé)</th><td>{{ $bilan->nombrePrevues() }} · {{ $fcfa($bilan->prevu()) }}</td></tr>
            <tr><th>Activités réalisées et validées</th><td>{{ $bilan->nombreRealisees() }} · {{ $fcfa($bilan->realise()) }}</td></tr>
            <tr><th>Taux de réalisation</th><td>{{ $bilan->tauxRealisation() !== null ? $nb($bilan->tauxRealisation()).' %' : '-' }}</td></tr>
            <tr><th>Taux d’exécution financière</th><td>{{ $bilan->tauxExecution() !== null ? $nb($bilan->tauxExecution()).' %' : '-' }}</td></tr>
            @if ($bilan->horsProgramme->isNotEmpty())
                <tr><th>Réalisées hors programme</th><td>{{ $bilan->horsProgramme->count() }} · {{ $fcfa($bilan->horsProgrammeMontant()) }}</td></tr>
            @endif
        </table>
        <table class="donnees">
            <tr><th>Activité</th><th class="nombre">Prévu</th><th class="nombre">Réalisé</th><th class="nombre">Écart</th><th>État</th></tr>
            @foreach ($bilan->lignes as $l)
                <tr>
                    <td>{{ $l['ligne']->designation ?: 'Non renseignée' }}@if ($l['periode'])<br><span class="note">{{ $l['periode'] }}</span>@endif</td>
                    <td class="nombre">{{ $fcfa($l['prevu']) }}</td>
                    <td class="nombre">{{ $l['realise'] !== null ? $fcfa($l['realise']) : '-' }}</td>
                    <td class="nombre">{{ $l['ecart'] !== null ? ($l['ecart'] > 0 ? '+' : '').$fcfa($l['ecart']) : '-' }}</td>
                    <td>{{ $l['etat']['libelle'] }}</td>
                </tr>
            @endforeach
        </table>
    @else
        <p class="vide">Pas de programme réaménagé {{ $annee - 1 }} avec quitus délivré : aucun bilan prévu / réalisé.</p>
    @endif

    {{-- 5. Programmes --}}
    <div class="saut"></div>
    <h1>5. Programmes d’activités {{ $annee }}</h1>
    @foreach (['5.1 Programme budgétisé '.$annee => $programme, '5.2 Programme réaménagé '.$annee => $reamenage] as $titre => $doc)
        <h2>{{ $titre }}</h2>
        @if ($doc)
            <p class="note">Statut : {{ $statut($doc) }}.</p>
            <table class="donnees">
                <tr><th>Activité</th><th class="nombre">Montant</th><th>Partenaires</th><th>Période</th></tr>
                @foreach ($lignesParSousAxe($doc) as $sousAxe => $lignes)
                    <tr class="groupe"><td colspan="4">{{ $sousAxe }}</td></tr>
                    @foreach ($lignes as $ligne)
                        <tr><td>{{ $ligne->designation ?: 'Non renseignée' }}</td><td class="nombre">{{ $fcfa($ligne->montant) }}</td><td>{{ is_numeric($ligne->contribution_partenaires) ? $fcfa($ligne->contribution_partenaires) : ($ligne->contribution_partenaires ?: '') }}</td><td>{{ $ligne->periode() ?? '-' }}</td></tr>
                    @endforeach
                @endforeach
                <tr class="total"><td>Total</td><td class="nombre">{{ $fcfa($doc->budgetLines->sum('montant')) }}</td><td colspan="2"></td></tr>
            </table>
        @else
            <p class="vide">{{ str_contains($titre, 'réaménagé') ? 'Pas encore de programme réaménagé : il est déposé après la session d’arbitrage.' : 'Aucun programme budgétisé transmis.' }}</p>
        @endif
    @endforeach

    {{-- 6. Pondération --}}
    <div class="saut"></div>
    <h1>6. Pondération</h1>
    @if ($pondere)
        <p>Score : <strong>{{ $nb($allocation->score_total) }} / {{ $nb($pointsMax) }}</strong> points · catégorie <strong>{{ $categorie }}</strong>.
            @if ($propositions)<span class="note">La colonne « Proposition » reprend la note proposée par la plateforme à partir du dossier lors du dernier enregistrement ; la note retenue est celle de la DSHN.</span>@endif</p>
        <table class="donnees compacte">
            <tr><th>Critère</th><th class="nombre">Barème</th><th class="nombre">Note</th><th class="nombre">Proposition</th><th>Commentaire de la DSHN</th></tr>
            @foreach ($rubriques as $rubrique)
                <tr class="groupe"><td>{{ $rubrique['rubrique'] }}</td><td class="nombre">{{ $nb($rubrique['rubrique_max']) }}</td><td class="nombre">{{ $nb(collect($rubrique['criteres'])->sum(fn ($c) => (float) ($scores[$c['slug']] ?? 0))) }}</td><td colspan="2"></td></tr>
                @foreach ($rubrique['criteres'] as $critere)
                    @php
                        $note = $scores[$critere['slug']] ?? null;
                        $prop = $propositions[$critere['slug']] ?? null;
                        $ecart = PropositionPonderation::ecartImportant($note, $prop, (float) $critere['max']);
                    @endphp
                    <tr>
                        <td>{{ $critere['label'] }}</td>
                        <td class="nombre">{{ $nb($critere['max']) }}</td>
                        <td class="nombre">{{ $nb($note) }}</td>
                        <td class="nombre @if ($ecart) ecart @endif">{{ $nb($prop) }}</td>
                        <td>{{ $commentaires[$critere['slug']] ?? '' }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="total"><td>Total</td><td class="nombre">{{ $nb($pointsMax) }}</td><td class="nombre">{{ $nb($allocation->score_total) }}</td><td colspan="2"></td></tr>
        </table>
    @else
        <p class="vide">La pondération de cette fédération n’a pas encore commencé.</p>
    @endif

    {{-- 7. Évolution --}}
    <h1 style="margin-top: 14px;">7. Évolution sur les dernières campagnes</h1>
    @if ($evolution['synthese'])<p>{{ $evolution['synthese'] }}</p>@endif
    <table class="donnees compacte">
        <tr><th>Campagne</th><th class="nombre">Score</th><th>Catégorie · rang</th><th class="nombre">Proposé</th><th class="nombre">Arbitré</th><th class="nombre">Final</th><th class="nombre">Réalisation</th><th class="nombre">Exécution</th><th>Quitus</th></tr>
        @foreach ($evolution['lignes'] as $l)
            <tr>
                <td>{{ $l['annee'] }}{{ $l['en_cours'] ? ' (en cours)' : '' }}</td>
                @if (! $l['retenue'])
                    <td colspan="8">Non retenue pour cette campagne</td>
                @else
                    <td class="nombre">{{ $nb($l['score']) }}</td>
                    <td>{{ collect([$l['categorie'], $l['rang'] ? $l['rang'].' / '.$l['effectif'] : null])->filter()->implode(' · ') ?: '-' }}</td>
                    <td class="nombre">{{ $fcfa($l['propose']) }}</td>
                    <td class="nombre">{{ $fcfa($l['arbitre']) }}</td>
                    <td class="nombre">{{ $fcfa($l['final']) }}</td>
                    <td class="nombre">{{ $l['realisation'] !== null ? $nb($l['realisation']).' %' : '-' }}</td>
                    <td class="nombre">{{ $l['execution'] !== null ? $nb($l['execution']).' %' : '-' }}</td>
                    <td>{{ $l['quitus'] ? 'Délivré' : '-' }}{{ $l['delai'] !== null ? ' · '.$nb($l['delai']).' % dans le délai' : '' }}</td>
                @endif
            </tr>
        @endforeach
    </table>
</body>
</html>
