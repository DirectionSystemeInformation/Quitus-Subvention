<?php

namespace Tests\Recette;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\CanvasAxe;
use App\Models\CanvasSousAxe;
use App\Models\PonderationCritere;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;

/** Cas 72 à 93 : campagne de subvention, de la création (étape 3) à la délivrance du quitus (étape 12). */
class D_CampagneTest extends RecetteTestCase
{
    private User $dshn;

    private User $dg;

    private User $comite;

    private User $ministre;

    /** @var array<string, User> */
    private array $f = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(10, 0));
        $axe = CanvasAxe::create(['code' => 'I', 'label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sort_order' => 1]);
        CanvasSousAxe::create(['canvas_axe_id' => $axe->id, 'code' => 'I.1', 'label' => 'Compétitions nationales', 'lignes_count' => 1, 'sort_order' => 1]);
        $this->dshn = $this->compte('dshn');
        $this->dg = $this->compte('dg');
        $this->comite = $this->compte('comite_arbitrage');
        $this->ministre = $this->compte('ministre');
        // Trois fédérations retenues : programme budgétisé 2027 validé (pas de quitus 2026, donc pas de rapport exigé).
        foreach (['Judo', 'Boxe', 'Lutte'] as $sport) {
            $this->f[$sport] = $this->federation($sport);
            $this->programme($this->f[$sport], 'programme_budgetise', 'valide');
        }
        $this->f['Tennis'] = $this->federation('Tennis'); // sans programme validé : non retenue
    }

    private function programme(User $federation, string $type, string $statut, array $lignes = [['Championnat national', 6e6], ['Stage des entraîneurs', 2e6]]): Report
    {
        $report = Report::create(['user_id' => $federation->id, 'type' => $type, 'year' => 2027, 'status' => $statut]);
        foreach ($lignes as $i => [$designation, $montant]) {
            $report->budgetLines()->create(['axe' => 'I', 'axe_label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales',
                'numero_ligne' => $i + 1, 'designation' => $designation, 'montant' => $montant, 'date' => '2027-0'.($i + 3).'-10', 'date_fin' => '2027-0'.($i + 3).'-14']);
        }

        return $report;
    }

    private function show(Campaign $campagne): \Illuminate\Testing\TestResponse
    {
        return $this->get(route('campagnes.show', $campagne));
    }

    /** Notes : une fraction du maximum de chaque critère (Judo 85 %, Boxe 60 %, Lutte 35 %). */
    private function notes(Campaign $campagne, CampaignAllocation $allocation, ?float $fraction = null, bool $incomplet = false): array
    {
        $fraction ??= ['Judo' => 0.85, 'Boxe' => 0.6, 'Lutte' => 0.35][str_replace('Fédération Burkinabè de ', '', $allocation->federation->federation_name)] ?? 0.5;
        $notes = [];
        foreach (array_values($campagne->fresh()->grille()->criteres()) as $i => $critere) {
            $notes[$critere['slug']] = $incomplet && $i % 2 ? '' : round($critere['max'] * $fraction, 1);
        }

        return $notes;
    }

    /** Fait avancer la campagne par les actions des acteurs, jusqu'à l'étape voulue. */
    private function avancer(Campaign $campagne, int $jusqua): Campaign
    {
        while ($campagne->fresh()->etape < $jusqua) {
            $campagne = $campagne->fresh();
            $etape = $campagne->etape;
            match ($etape) {
                3 => $this->actingAs($this->dshn)->post(route('campagnes.traitement', $campagne)),
                4 => (function () use ($campagne) {
                    $this->actingAs($this->dshn);
                    foreach ($campagne->allocations()->with('federation')->get() as $allocation) {
                        $this->post(route('campagnes.ponderation.update', $campagne), ['scores' => [$allocation->id => $this->notes($campagne, $allocation)]]);
                    }
                    $this->post(route('campagnes.ponderation.confirm', $campagne));
                })(),
                5 => $this->actingAs($this->dshn)->post(route('campagnes.categorisation.confirm', $campagne)),
                6 => (function () use ($campagne) {
                    $this->actingAs($this->dshn)->post(route('campagnes.repartition.update', $campagne), ['bareme' => $this->bareme($campagne)]);
                    $this->post(route('campagnes.submit-dg', $campagne));
                })(),
                7 => $this->actingAs($this->dg)->post(route('campagnes.dg.validate', $campagne)),
                8 => (function () use ($campagne) {
                    $this->actingAs($this->comite)->post(route('campagnes.arbitrage.update', $campagne), ['montants' => []]);
                    $this->post(route('campagnes.arbitrage.finalize', $campagne));
                })(),
                9 => $this->actingAs($this->ministre)->post(route('campagnes.ministre.validate', $campagne)),
                10 => $this->actingAs($this->comite)->post(route('campagnes.session.organize', $campagne), ['session_arbitrage_date' => '2026-12-04']),
                default => throw new \RuntimeException("Étape $etape : avance automatique non prévue."),
            };
            if ($campagne->fresh()->etape === $etape) {
                throw new \RuntimeException("La campagne n'a pas quitté l'étape $etape pendant la préparation du cas.");
            }
        }
        // Les messages des actions de préparation ne doivent pas apparaître dans le cas.
        $this->flushSession();

        return $campagne->fresh();
    }

    /** Barème par palier : de 12 000 000 FCFA (premier palier) à 2 000 000 FCFA. */
    private function bareme(Campaign $campagne): array
    {
        $bareme = [];
        foreach (array_values($campagne->grille()->paliers()) as $i => $palier) {
            $bareme[$palier] = max(2e6, 12e6 - $i * 1e6);
        }

        return $bareme;
    }

    private function campagne(int $etape): Campaign
    {
        return $this->avancer(Campaign::create(['annee_n1' => 2027, 'etape' => 3]), $etape);
    }

    public function test_cas_72_creation_d_une_campagne(): void
    {
        Campaign::create(['annee_n1' => 2025, 'etape' => 12, 'statut' => 'termine']);
        Campaign::create(['annee_n1' => 2026, 'etape' => 8]);
        $this->actingAs($this->dshn);
        $this->etape(72, 1, function () {
            $page = $this->get(route('campagnes.index'))->assertOk();
            $this->voir($page, 'Toutes les campagnes', 'Ouvrir une campagne', '2026', '2025');

            return $this->obtenu($page).' avec la campagne en cours (2026), « Ouvrir une campagne » et « Toutes les campagnes » (2025, 2026)';
        }, 'Le bloc « Toutes les campagnes » n\'apparaît qu\'à partir de deux campagnes : deux campagnes (2025 terminée, 2026 en cours) ont été créées pour ce cas.');
        $this->etape(72, 2, function () {
            $url = $this->formulaire($this->get(route('campagnes.index')), 'Créer la campagne');
            $page = $this->envoyer('post', $url, ['annee_n1' => 2027], route('campagnes.index'));
            $this->voir($page, 'Campagne 2027 créée.');
            $this->assertSame(3, Campaign::where('annee_n1', 2027)->value('etape'));
            $this->assertMatchesRegularExpression('/circuit détaillé .{1,12}tape 3</u', (string) $page->getContent());
            $this->voir($this->get(route('campagnes.index')), 'Étape 3 sur 12');

            return $this->messages($page).' ; la campagne s\'ouvre à l\'étape 3 (« Voir le circuit détaillé · étape 3 » ; liste des campagnes : « Étape 3 sur 12 »)';
        });
        $this->etape(72, 3, function () {
            $page = $this->envoyer('post', route('campagnes.store'), ['annee_n1' => 2026], route('campagnes.index'));
            $this->voir($page, 'La campagne 2026 existe déjà : ouvrez-la depuis la liste des campagnes.');

            return $this->messages($page);
        });
    }

    public function test_cas_73_traitement_et_lancement_de_la_ponderation(): void
    {
        $campagne = Campaign::create(['annee_n1' => 2027, 'etape' => 3]);
        $this->actingAs($this->dshn);
        $this->etape(73, 1, function () use ($campagne) {
            $page = $this->show($campagne)->assertOk();
            $this->voir($page, 'Traitement des rapports reçus', '3 fédérations seront retenues');
            if (! str_contains($this->texte($page), 'Fédération Burkinabè de Judo')) {
                throw new \RuntimeException('« Traitement des rapports reçus » s\'affiche avec le nombre « 3 fédérations seront retenues », mais sans la liste nominative des fédérations retenues (seules les fédérations en attente de rapport sont nommées). Écart avec la réponse attendue.');
            }

            return $this->obtenu($page).' : « Traitement des rapports reçus » avec les fédérations retenues';
        });
        $this->etape(73, 2, function () use ($campagne) {
            $sauvegarde = PonderationCritere::all();
            PonderationCritere::query()->delete();
            $page = $this->envoyer('post', route('campagnes.traitement', $campagne), [], route('campagnes.show', $campagne));
            $this->voir($page, 'Aucun critère de pondération n\'est paramétré. Renseignez la grille avant de lancer la pondération.');
            $this->assertSame(3, $campagne->fresh()->etape);
            foreach ($sauvegarde as $critere) {
                PonderationCritere::forceCreate($critere->getAttributes());
            }

            return $this->messages($page).' ; la campagne reste à l\'étape 3';
        });
        $this->etape(73, 3, function () use ($campagne) {
            $url = $this->formulaire($this->show($campagne), 'Lancer la pondération');
            $page = $this->envoyer('post', $url, [], route('campagnes.show', $campagne));
            $this->voir($page, '3 fédérations retenues : pondération ouverte.');
            $campagne->refresh();
            $this->assertSame(4, $campagne->etape);
            $this->assertNotEmpty($campagne->grille_ponderation, 'La grille n\'est pas figée pour la campagne');
            $this->assertFalse($campagne->allocations()->where('user_id', $this->f['Tennis']->id)->exists());

            return $this->messages($page).' ; passage à l\'étape 4 « Pondération des activités » ; grille figée pour la campagne';
        });
    }

    public function test_cas_74_ponderation_du_dossier_d_une_federation(): void
    {
        $campagne = $this->campagne(4);
        $judo = $campagne->allocations()->where('user_id', $this->f['Judo']->id)->firstOrFail();
        $this->actingAs($this->dshn);
        $this->etape(74, 1, function () use ($campagne, $judo) {
            $url = $this->lien($this->show($campagne), 'Pondérer');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Dossier de la fédération', 'Enregistrer les scores');

            return $this->obtenu($page).' : critères à côté du « Dossier de la fédération »';
        });
        $this->partiel(74, 2, function () use ($campagne, $judo) {
            $page = $this->get(route('campagnes.ponderation.federation', [$campagne, $judo]));
            $this->voir($page, 'Reprendre les propositions des');
            $this->assertMatchesRegularExpression('/data-proposition="[\d.]+"/', $page->getContent());

            return 'Bouton « '.(preg_match('/Reprendre les propositions des \d+ critères vides/u', $this->texte($page), $m) ? $m[0] : 'Reprendre les propositions').' » ; les notes proposées par la plateforme sont présentes dans la page';
        }, 'le report des propositions dans les critères vides se fait en JavaScript (ponderation-dossier.js).');
        $this->etape(74, 3, function () use ($campagne, $judo) {
            $notes = $this->notes($campagne, $judo);
            $page = $this->envoyer('post', route('campagnes.ponderation.update', $campagne), ['scores' => [$judo->id => $notes]], route('campagnes.ponderation.federation', [$campagne, $judo]));
            $this->voir($page, 'Scores de Fédération Burkinabè de Judo enregistrés :', count($notes).' / '.count($notes).' critères');

            return $this->messages($page).' ; retour à la liste avec l\'avancement mis à jour';
        });
        $this->partiel(74, 4, function () use ($campagne, $judo) {
            $html = $this->get(route('campagnes.ponderation.federation', [$campagne, $judo]))->getContent();
            $this->assertMatchesRegularExpression('/type="number"[^>]*max="[\d.]+"|max="[\d.]+"[^>]*type="number"/', $html);
            $critere = array_values($campagne->grille()->criteres())[0];
            $notes = $this->notes($campagne, $judo);
            $notes[$critere['slug']] = $critere['max'] + 50;
            $this->post(route('campagnes.ponderation.update', $campagne), ['scores' => [$judo->id => $notes]]);
            $enregistre = $judo->fresh()->criteres_scores[$critere['slug']];
            $this->assertEquals($critere['max'], $enregistre);

            return 'Champs de note bornés par le maximum du critère ; note forcée à '.($critere['max'] + 50).' pour « '.$critere['label'].' » : ramenée au maximum ('.$enregistre.')';
        }, 'le signalement du champ et le blocage de l\'envoi par le navigateur.');
    }

    public function test_cas_75_validation_de_la_ponderation(): void
    {
        $campagne = $this->campagne(4);
        $this->actingAs($this->dshn);
        $allocations = $campagne->allocations()->with('federation')->get();
        foreach ($allocations as $allocation) {
            $this->post(route('campagnes.ponderation.update', $campagne), ['scores' => [$allocation->id => $this->notes($campagne, $allocation, null, in_array($allocation->federation->federation_name, ['Fédération Burkinabè de Lutte', 'Fédération Burkinabè de Boxe'], true))]]);
        }
        $this->etape(75, 1, function () use ($campagne) {
            $page = $this->show($campagne);
            $this->voir($page, 'Pondération par activité par fédération', 'Récapitulatif par rubrique par fédération', 'Télécharger en Excel');

            $recap = $this->fichier($this->get(route('campagnes.recap.export', $campagne)), 'xlsx');
            $ponderation = $this->get(route('campagnes.ponderation.export', $campagne));
            if ($ponderation->getStatusCode() !== 200) {
                throw new \RuntimeException('Les deux tableaux s\'affichent. Récapitulatif par rubrique : '.$recap.'. Mais « Télécharger en Excel » du tableau « Pondération par activité par fédération » aboutit à '.$this->statut($ponderation, $ponderation->getStatusCode()).' : l\'adresse /campagnes/{id}/ponderation/export est captée par la route /campagnes/{id}/ponderation/{allocation}, déclarée avant elle (routes/web.php lignes 239 et 247), qui cherche une fédération nommée « export ».');
            }

            return 'Tableaux affichés ; '.$this->fichier($ponderation, 'xlsx').' ; '.$recap;
        });
        $this->partiel(75, 2, function () use ($campagne) {
            $html = $this->normaliser(html_entity_decode((string) $this->show($campagne)->getContent(), ENT_QUOTES | ENT_HTML5));
            $this->assertMatchesRegularExpression('/data-confirm="[^"]*n\'ont pas tous leurs critères renseignés : les critères vides comptent 0\./u', $html);

            return 'La confirmation prévue signale « … fédérations n\'ont pas tous leurs critères renseignés : les critères vides comptent 0. » ; annulation sans envoi';
        }, 'l\'affichage de la fenêtre de confirmation et l\'annulation se font dans le navigateur.');
        $this->etape(75, 3, function () use ($campagne) {
            $url = $this->formulaire($this->show($campagne), 'Valider la pondération et calculer les catégories');
            $page = $this->envoyer('post', $url, [], route('campagnes.show', $campagne));
            $this->voir($page, 'Pondération validée : catégorisation calculée.');
            $this->assertSame(5, $campagne->fresh()->etape);

            return $this->messages($page).' ; passage à l\'étape 5';
        });
    }

    public function test_cas_76_confirmation_de_la_categorisation(): void
    {
        $campagne = $this->campagne(5);
        $this->actingAs($this->dshn);
        $this->etape(76, 1, function () use ($campagne) {
            $page = $this->show($campagne);
            $this->voir($page, 'Catégorisation des fédérations');
            $categories = $campagne->allocations()->with('federation')->get()->map(fn ($a) => str_replace('Fédération Burkinabè de ', '', $a->federation->federation_name).' '.$a->categorie_ajustee)->implode(', ');
            if (! str_contains($this->texte($page), 'Classement et montant proposé par fédération')) {
                throw new \RuntimeException('« Catégorisation des fédérations » s\'affiche avec les catégories calculées ('.$categories.') dans le « Récapitulatif des fédérations », mais le document « Classement et montant proposé par fédération » n\'est pas proposé à l\'étape 5 : la vue ne l\'affiche qu\'une fois des montants répartis (étape 6, resources/views/campaign/show.blade.php ligne 175). Écart entre le cas de test et le comportement voulu par le code.');
            }

            return $this->obtenu($page).' : « Catégorisation des fédérations » et « Classement et montant proposé par fédération » ('.$categories.')';
        });
        $this->etape(76, 2, function () use ($campagne) {
            $url = $this->formulaire($this->show($campagne), 'Confirmer et passer à la répartition');
            $page = $this->envoyer('post', $url, [], route('campagnes.show', $campagne));
            $this->voir($page, 'Catégorisation confirmée : passage à la répartition.');
            $this->assertSame(6, $campagne->fresh()->etape);

            return $this->messages($page).' ; passage à l\'étape 6';
        });
    }

    public function test_cas_77_repartition_de_la_subvention(): void
    {
        $campagne = $this->campagne(6);
        $this->actingAs($this->dshn);
        $this->partiel(77, 1, function () use ($campagne) {
            $page = $this->show($campagne);
            $this->voir($page, 'Simulateur de répartition');
            $this->assertStringContainsString('repartition-simulateur.js', $page->getContent());

            return 'Simulateur de répartition affiché (enveloppe, barème par palier)';
        }, 'le recalcul des montants à l\'écran se fait en JavaScript (repartition-simulateur.js).');
        $this->partiel(77, 2, function () use ($campagne) {
            $this->voir($this->show($campagne), 'Ajuster le barème à l\'enveloppe');

            return 'Bouton « Ajuster le barème à l\'enveloppe » présent';
        }, 'l\'ajustement du barème est un calcul du navigateur, sans requête au serveur.');
        $this->etape(77, 3, function () use ($campagne) {
            $url = $this->formulaire($this->show($campagne), 'Enregistrer la répartition');
            $page = $this->envoyer('post', $url, ['bareme' => $this->bareme($campagne)], route('campagnes.show', $campagne));
            $this->voir($page, 'Répartition mise à jour.');
            $montants = $campagne->allocations()->with('federation')->get()->map(fn ($a) => str_replace('Fédération Burkinabè de ', '', $a->federation->federation_name).' '.number_format((float) $a->montant_propose, 0, ',', ' '))->implode(', ');

            return $this->messages($page).' (montants proposés : '.$montants.' FCFA)';
        });
    }

    public function test_cas_78_soumission_au_directeur_general(): void
    {
        $campagne = $this->campagne(6);
        $this->actingAs($this->dshn)->post(route('campagnes.repartition.update', $campagne), ['bareme' => $this->bareme($campagne)]);
        $this->etape(78, 1, function () use ($campagne) {
            $url = $this->formulaire($this->show($campagne), 'Soumettre au Directeur Général');
            $page = $this->envoyer('post', $url, [], route('campagnes.show', $campagne));
            $this->voir($page, 'Répartition soumise au Directeur Général.');
            $this->assertSame(7, $campagne->fresh()->etape);
            if ($this->dg->fresh()->notifications()->doesntExist()) {
                throw new \RuntimeException($this->messages($page).' ; la campagne passe bien à l\'étape 7, mais le Directeur Général ne reçoit aucun avis : CampaignController::submitToDg n\'envoie pas de notification.');
            }

            return $this->messages($page).' ; passage à l\'étape 7 ; le DG reçoit un avis';
        });
    }

    public function test_cas_79_pre_validation_par_le_dg(): void
    {
        $campagne = $this->campagne(7);
        $this->actingAs($this->dg);
        $this->etape(79, 1, function () use ($campagne) {
            $this->get(route('campagnes.index'))->assertOk()->assertSee(route('campagnes.show', $campagne), false);
            $page = $this->ouvrir(route('campagnes.show', $campagne))->assertOk();
            $this->voir($page, 'Pré-validation du Directeur Général', 'Fédération Burkinabè de Judo');

            return $this->obtenu($page).' : « Pré-validation du Directeur Général » et tableau de répartition';
        });
        $this->etape(79, 2, function () use ($campagne) {
            $url = $this->formulaire($this->show($campagne), 'Valider la répartition');
            $page = $this->envoyer('post', $url, [], route('campagnes.show', $campagne));
            $this->voir($page, 'Répartition pré-validée.');
            $this->assertSame(8, $campagne->fresh()->etape);

            return $this->messages($page).' ; passage à l\'étape 8 « Arbitrage budgétaire »';
        });
    }

    public function test_cas_80_rejet_par_le_dg(): void
    {
        $campagne = $this->campagne(7);
        $this->actingAs($this->dg);
        $this->etape(80, 1, function () use ($campagne) {
            $page = $this->envoyer('post', route('campagnes.dg.reject', $campagne), ['rejection_reason' => ''], route('campagnes.show', $campagne));
            $this->assertSame(7, $campagne->fresh()->etape);

            return 'Rejet refusé : '.($this->messages($page) ?: 'aucun message');
        });
        $this->etape(80, 2, function () use ($campagne) {
            $page = $this->envoyer('post', route('campagnes.dg.reject', $campagne), ['rejection_reason' => 'Enveloppe de la catégorie A trop élevée.'], route('campagnes.show', $campagne));
            $this->voir($page, 'Répartition rejetée : retour à la DSHN.');
            $this->assertSame(6, $campagne->fresh()->etape);

            return $this->messages($page).' ; la campagne revient à l\'étape 6';
        });
    }

    public function test_cas_81_arbitrage_par_le_comite(): void
    {
        $campagne = $this->campagne(8);
        $judo = $campagne->allocations()->where('user_id', $this->f['Judo']->id)->firstOrFail();
        $this->actingAs($this->comite);
        $this->etape(81, 1, function () use ($campagne, $judo) {
            $page = $this->show($campagne);
            $this->voir($page, 'Arbitrage de la répartition');
            $this->assertStringContainsString('name="montants['.$judo->id.']"', $page->getContent());

            return $this->obtenu($page).' : « Arbitrage de la répartition » avec les montants modifiables';
        });
        $this->etape(81, 2, function () use ($campagne, $judo) {
            $url = $this->formulaire($this->show($campagne), 'Enregistrer l\'arbitrage');
            $page = $this->envoyer('post', $url, ['montants' => [$judo->id => 9500000]], route('campagnes.show', $campagne));
            $this->voir($page, 'Arbitrage enregistré.');
            $this->assertEquals(9500000, $judo->fresh()->montant_arbitre);

            return $this->messages($page).' (Judo : 9 500 000 FCFA)';
        });
    }

    public function test_cas_82_finalisation_de_l_arbitrage(): void
    {
        $campagne = $this->campagne(8);
        $this->actingAs($this->comite)->post(route('campagnes.arbitrage.update', $campagne), ['montants' => []]);
        $this->etape(82, 1, function () use ($campagne) {
            $url = $this->formulaire($this->show($campagne), 'Finaliser l\'arbitrage');
            $page = $this->envoyer('post', $url, [], route('campagnes.show', $campagne));
            $this->voir($page, 'Arbitrage finalisé : soumis au Ministre.');
            $this->assertSame(9, $campagne->fresh()->etape);

            return $this->messages($page).' ; passage à l\'étape 9';
        });
    }

    public function test_cas_83_validation_par_le_ministre(): void
    {
        $campagne = $this->campagne(9);
        $this->actingAs($this->ministre);
        $this->etape(83, 1, function () use ($campagne) {
            $page = $this->show($campagne);
            $this->voir($page, 'Validation du Ministre', 'Récapitulatif des fédérations', 'Montant arbitré');
            if (! str_contains($this->texte($page), 'Répartition définitive par fédération')) {
                throw new \RuntimeException('« Validation du Ministre » s\'affiche avec le « Récapitulatif des fédérations » (montants proposés et arbitrés), mais pas la « Répartition définitive par fédération » : ce document n\'existe qu\'après la validation du Ministre et n\'est proposé qu\'à la DSHN (resources/views/campaign/show.blade.php lignes 178 et 481). Écart entre le cas de test et le comportement du code.');
            }

            return $this->obtenu($page).' : « Validation du Ministre » et « Répartition définitive par fédération »';
        });
        $this->etape(83, 2, function () use ($campagne) {
            $url = $this->formulaire($this->show($campagne), 'Valider la répartition');
            $page = $this->envoyer('post', $url, [], route('campagnes.show', $campagne));
            $this->voir($page, 'Répartition validée par le Ministre.');
            $this->assertSame(10, $campagne->fresh()->etape);

            return $this->messages($page).' ; passage à l\'étape 10';
        });
    }

    public function test_cas_84_rejet_par_le_ministre(): void
    {
        $campagne = $this->campagne(9);
        $this->actingAs($this->ministre);
        $this->etape(84, 1, function () use ($campagne) {
            $page = $this->envoyer('post', route('campagnes.ministre.reject', $campagne), ['rejection_reason' => 'Revoir la part de la catégorie C.'], route('campagnes.show', $campagne));
            $this->voir($page, 'Répartition rejetée : retour au Comité d\'arbitrage.');
            $this->assertSame(8, $campagne->fresh()->etape);

            return $this->messages($page).' ; la campagne revient à l\'étape 8';
        });
    }

    public function test_cas_85_session_d_arbitrage(): void
    {
        $campagne = $this->campagne(10);
        $this->actingAs($this->comite);
        $this->etape(85, 1, function () use ($campagne) {
            $page = $this->show($campagne);
            $this->voir($page, 'Session d\'arbitrage avec les fédérations', 'Date de la session');

            return $this->obtenu($page).' : « Session d\'arbitrage avec les fédérations » avec le champ « Date de la session »';
        });
        $this->etape(85, 2, function () use ($campagne) {
            $this->assertMatchesRegularExpression('/name="session_arbitrage_date"[^>]*required|required[^>]*name="session_arbitrage_date"/', $this->show($campagne)->getContent());
            $page = $this->envoyer('post', route('campagnes.session.organize', $campagne), ['session_arbitrage_date' => ''], route('campagnes.show', $campagne));
            $this->assertSame(10, $campagne->fresh()->etape);

            return 'Champ « Date de la session » obligatoire (attribut required) ; envoi forcé sans date refusé : '.($this->messages($page) ?: 'aucun message');
        });
        $this->etape(85, 3, function () use ($campagne) {
            $url = $this->formulaire($this->show($campagne), 'Marquer la session comme organisée');
            $page = $this->envoyer('post', $url, ['session_arbitrage_date' => '2026-12-04'], route('campagnes.show', $campagne));
            $this->voir($page, 'Session d\'arbitrage organisée.');
            $this->assertSame(11, $campagne->fresh()->etape);

            return $this->messages($page).' ; passage à l\'étape 11 « Réception des programmes réaménagés »';
        });
        $this->etape(85, 4, function () {
            $autre = Campaign::create(['annee_n1' => 2028, 'etape' => 3]);
            $campagne = Campaign::where('annee_n1', 2027)->first();
            $campagne->update(['etape' => 10]);
            $this->actingAs($this->dshn);
            $page = $this->show($campagne)->assertOk();
            $this->pasVoir($page, 'Marquer la session comme organisée');
            $campagne->update(['etape' => 11]);

            return 'Campagne à l\'étape 10 ouverte par l\'agent DSHN : aucun bouton d\'enregistrement de la session';
        });
    }

    /** Campagne à l'étape 11 ; programme réaménagé de Judo soumis, ceux de Boxe et Lutte validés (Lutte : vide). */
    private function campagneReamenagement(): Campaign
    {
        $campagne = $this->campagne(11);
        $this->programme($this->f['Judo'], 'programme_reamenage', 'soumis');
        $this->programme($this->f['Boxe'], 'programme_reamenage', 'valide');
        Report::create(['user_id' => $this->f['Lutte']->id, 'type' => 'programme_reamenage', 'year' => 2027, 'status' => 'valide']);

        return $campagne;
    }

    public function test_cas_86_validation_d_un_programme_reamenage(): void
    {
        $campagne = $this->campagneReamenagement();
        $reamenage = Report::where('user_id', $this->f['Judo']->id)->where('type', 'programme_reamenage')->firstOrFail();
        $this->actingAs($this->dshn);
        $this->etape(86, 1, function () use ($campagne) {
            $page = $this->show($campagne);
            $this->voir($page, 'Programmes réaménagés et délivrance du quitus', 'En attente du réaménagement');
            $this->assertMatchesRegularExpression('/Judo.{0,800}?En attente du réaménagement/su', $this->texte($page));

            return 'Section « Programmes réaménagés et délivrance du quitus » : chaque fédération avec son montant final ; Judo « En attente du réaménagement »';
        });
        $this->etape(86, 2, function () use ($reamenage) {
            $url = $this->lien($this->get(route('dshn.programmes.index', ['type' => 'programme_reamenage'])), 'Examiner');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Championnat national', '6 000 000');

            return $this->obtenu($page).' : programme réaménagé par axe avec les montants';
        });
        $this->etape(86, 3, function () use ($campagne, $reamenage) {
            $url = $this->formulaire($this->get(route('activity-form.show', $reamenage)), 'Valider le document');
            $page = $this->envoyer('post', $url, [], route('activity-form.show', $reamenage));
            $this->voir($page, 'Programme d\'activités réaménagé (2027) validé.');
            $this->assertNotNull($this->f['Judo']->fresh()->notifications()->first());
            $this->assertMatchesRegularExpression('/Judo.{0,800}?Préparer le quitus/su', $this->texte($this->show($campagne)));

            return $this->messages($page).' ; la fédération reçoit un avis ; « Préparer le quitus » apparaît pour Judo dans la campagne';
        });
    }

    public function test_cas_87_preparation_et_apercu_du_quitus(): void
    {
        $campagne = $this->campagneReamenagement();
        $this->actingAs($this->dshn);
        $this->etape(87, 1, function () use ($campagne) {
            $url = $this->lien($this->show($campagne), 'Préparer le quitus');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Activités et délai de justification');

            return $this->obtenu($page).' : « Activités et délai de justification »';
        });
        $this->etape(87, 2, function () use ($campagne) {
            $boxe = $this->f['Boxe'];
            $url = $this->formulaire($this->get(route('campagnes.quitus.prepare', [$campagne, $boxe])), 'Aperçu du PDF');
            $reponse = $this->post($url);
            $resultat = $this->fichier($reponse, 'pdf');
            $this->assertNull($campagne->allocations()->where('user_id', $boxe->id)->value('quitus_delivered_at'));

            return 'Aperçu affiché dans le navigateur : '.$resultat.' ; rien n\'est enregistré (quitus non délivré)';
        });
        $this->etape(87, 3, function () use ($campagne) {
            $texte = $this->texte($this->show($campagne));
            $this->assertMatchesRegularExpression('/Judo.{0,800}?En attente du réaménagement/su', $texte);
            $page = $this->get(route('campagnes.quitus.prepare', [$campagne, $this->f['Judo']]));
            $this->voir($page, 'Le programme réaménagé de cette fédération n\'est pas encore validé.');

            return 'Campagne : « En attente du réaménagement » pour Judo au lieu de « Préparer le quitus » ; page de préparation : « Le programme réaménagé de cette fédération n\'est pas encore validé. »';
        });
    }

    public function test_cas_88_delivrance_du_quitus(): void
    {
        $campagne = $this->campagneReamenagement();
        $boxe = $this->f['Boxe'];
        $this->actingAs($this->dshn);
        $this->etape(88, 1, function () use ($campagne, $boxe) {
            $url = $this->formulaire($this->get(route('campagnes.quitus.prepare', [$campagne, $boxe])), 'Délivrer le quitus');
            $page = $this->envoyer('post', $url, [], route('campagnes.quitus.prepare', [$campagne, $boxe]));
            $this->voir($page, 'Quitus délivré à Fédération Burkinabè de Boxe. Il est téléchargeable par la DSHN et par la fédération.');
            $this->assertSame(12, $campagne->fresh()->etape);
            $this->assertNotNull($boxe->fresh()->notifications()->first());

            return $this->messages($page).' ; la campagne passe à l\'étape 12 (premier quitus) ; avis à la fédération';
        });
        $this->etape(88, 2, function () use ($campagne, $boxe) {
            $page = $this->envoyer('post', route('campagnes.quitus.deliver', [$campagne, $boxe]), [], route('campagnes.quitus.prepare', [$campagne, $boxe]));
            $this->voir($page, 'Ce quitus a déjà été délivré.');

            return $this->messages($page);
        });
        $this->etape(88, 3, function () use ($campagne) {
            $lutte = $this->f['Lutte'];
            $page = $this->get(route('campagnes.quitus.prepare', [$campagne, $lutte]))->assertOk();
            $this->assertMatchesRegularExpression('/<button[^>]*disabled[^>]*>[^<]*(<[^>]+>[^<]*)*Délivrer le quitus|Délivrer le quitus/u', $page->getContent());
            $desactive = (bool) preg_match('/<button[^>]*\bdisabled\b[^>]*>(?:(?!<\/button>).)*Délivrer le quitus/su', $page->getContent());
            $force = $this->envoyer('post', route('campagnes.quitus.deliver', [$campagne, $lutte]), [], route('campagnes.quitus.prepare', [$campagne, $lutte]));
            $this->voir($force, 'Le programme réaménagé ne contient aucune activité : le quitus ne peut pas être délivré.');
            if (! $desactive) {
                throw new \RuntimeException('Bouton « Délivrer le quitus » non désactivé pour un programme vide. Délivrance forcée : '.$this->messages($force));
            }

            return 'Bouton « Délivrer le quitus » désactivé ; délivrance forcée : '.$this->messages($force);
        });
        $this->etape(88, 4, function () use ($campagne, $boxe) {
            $url = $this->lien($this->get(route('campagnes.quitus.prepare', [$campagne, $boxe])), 'Télécharger le quitus');

            return $this->fichier($this->get($url), 'pdf');
        });
        $this->etape(88, 5, function () use ($campagne) {
            // Judo : programme réaménagé validé puis quitus ; Lutte : programme complété puis quitus.
            Report::where('user_id', $this->f['Judo']->id)->where('type', 'programme_reamenage')->update(['status' => 'valide']);
            $lutte = Report::where('user_id', $this->f['Lutte']->id)->where('type', 'programme_reamenage')->firstOrFail();
            $lutte->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales', 'numero_ligne' => 1, 'designation' => 'Coupe nationale', 'montant' => 3e6, 'date' => '2027-04-01', 'date_fin' => '2027-04-03']);
            $this->post(route('campagnes.quitus.deliver', [$campagne, $this->f['Judo']]));
            $page = $this->envoyer('post', route('campagnes.quitus.deliver', [$campagne, $this->f['Lutte']]), [], route('campagnes.quitus.prepare', [$campagne, $this->f['Lutte']]));
            $this->assertSame('termine', $campagne->fresh()->statut);
            $liste = $this->get(route('campagnes.index'));
            $this->voir($liste, 'Campagne clôturée');

            return 'Dernier quitus délivré (Lutte) : '.$this->messages($page).' ; la campagne est clôturée (« Campagne clôturée »)';
        });
    }

    public function test_cas_89_comparaison_de_federations(): void
    {
        $campagne = $this->campagne(5);
        $ids = $campagne->allocations()->pluck('id')->take(3)->all();
        $this->actingAs($this->dshn);
        $this->etape(89, 1, function () use ($campagne, $ids) {
            $url = $this->lien($this->show($campagne), 'Comparer des fédérations');
            $page = $this->get(route('campagnes.comparer', [$campagne, 'federations' => $ids]))->assertOk();
            $this->voir($page, 'Fédération Burkinabè de Judo', 'Fédération Burkinabè de Boxe', 'Fédération Burkinabè de Lutte');

            return $this->obtenu($page).' : tableau de comparaison des 3 fédérations';
        });
        $this->etape(89, 2, fn () => $this->fichier($this->get(route('campagnes.comparer.pdf', [$campagne, 'federations' => $ids])), 'pdf'));
    }

    public function test_cas_90_historique_et_dossier_pdf(): void
    {
        $campagne = $this->campagne(5);
        $judo = $campagne->allocations()->where('user_id', $this->f['Judo']->id)->firstOrFail();
        $this->actingAs($this->dshn);
        $this->etape(90, 1, function () use ($campagne, $judo) {
            $this->assertStringContainsString(route('campagnes.evolution', [$campagne, $judo]), $this->show($campagne)->getContent());
            $page = $this->get(route('campagnes.evolution', [$campagne, $judo]))->assertOk();
            $this->voir($page, 'Fédération Burkinabè de Judo');

            return 'Panneau d\'évolution de la Fédération Burkinabè de Judo sur les dernières campagnes affiché';
        });
        $this->etape(90, 2, function () use ($campagne, $judo) {
            $resultat = $this->fichier($this->get(route('campagnes.dossier.pdf', [$campagne, $judo])), 'pdf');
            $this->assertTrue(ActivityLog::where('description', 'like', '%dossier%')->exists() || ActivityLog::where('action', 'downloaded')->exists(), 'Export non tracé');

            return $resultat.' ; export tracé dans le journal';
        });
    }

    public function test_cas_91_bilan_et_exports(): void
    {
        $campagne = $this->campagne(10);
        $this->actingAs($this->dshn);
        $this->etape(91, 1, function () use ($campagne) {
            $url = $this->lien($this->show($campagne), 'Bilan de la campagne (PDF)');

            return $this->fichier($this->get($url), 'pdf');
        });
        $this->etape(91, 2, function () use ($campagne) {
            return 'Classement : '.$this->fichier($this->get(route('campagnes.classement.export', $campagne)), 'xlsx')
                .' ; Répartition définitive : '.$this->fichier($this->get(route('campagnes.repartition-definitive.export', $campagne)), 'xlsx');
        });
    }

    public function test_cas_92_lecture_seule_hors_etape(): void
    {
        $campagne = $this->campagne(5);
        $this->actingAs($this->dg);
        $this->etape(92, 1, function () use ($campagne) {
            $page = $this->show($campagne)->assertOk();
            $html = (string) $page->getContent();
            $this->pasVoir($page, 'Valider la répartition', 'Enregistrer');
            $this->assertStringNotContainsString('js-reject-reason', $html, 'Un bouton « Rejeter » est proposé');
            preg_match_all('#<form\b[^>]*method="POST"[^>]*action="([^"]*/campagnes/[^"]*)"#i', $html, $actions);
            $this->assertSame([], $actions[1], 'Formulaires d\'action présents : '.implode(', ', $actions[1]));

            return $this->obtenu($page).' (étape 5) : consultable (récapitulatif des fédérations), aucun bouton valider, rejeter ou enregistrer';
        }, 'Le seul « Rejeter » présent dans le code de la page est celui de la fenêtre de motif commune à toutes les pages (masquée, layouts/dashboard.blade.php ligne 108) : aucun bouton ne l\'ouvre à cette étape.');
        $this->etape(92, 2, function () use ($campagne) {
            $reponse = $this->post(route('campagnes.dg.validate', $campagne));
            $resultat = $this->statut($reponse, 404);
            $this->assertSame(5, $campagne->fresh()->etape);

            return $resultat.' ; rien n\'est modifié (étape 5)';
        });
        $this->etape(92, 3, function () use ($campagne) {
            $campagne->update(['etape' => 7]);
            $resultat = $this->statut($this->actingAs($this->dshn)->post(route('campagnes.dg.validate', $campagne)), 403);
            $this->assertSame(7, $campagne->fresh()->etape);

            return $resultat.' : seul le Directeur Général peut pré-valider';
        });
    }

    public function test_cas_93_statistiques_nationales(): void
    {
        $campagne = $this->campagne(10);
        foreach (['DG' => $this->dg, 'Comité' => $this->comite, 'Ministre' => $this->ministre] as $profil => $compte) {
            if ($profil !== 'DG') {
                continue;
            }
        }
        $this->etape(93, 1, function () {
            $vus = [];
            foreach (['DG' => $this->dg, 'Comité' => $this->comite, 'Ministre' => $this->ministre] as $profil => $compte) {
                $page = $this->actingAs($compte)->get(route('statistiques.nationales', ['vue' => 'graphiques', 'annee' => 2027]))->assertOk();
                $this->voir($page, 'Fédérations par catégorie', 'Subvention par catégorie', 'Justifications par état', 'Classement de la campagne', 'Exécution financière par fédération');
                $vus[] = $profil;
            }

            return 'Graphiques « Fédérations par catégorie », « Subvention par catégorie », « Justifications par état », « Classement de la campagne » et « Exécution financière par fédération » affichés pour '.implode(', ', $vus);
        }, 'Graphiques dans l\'onglet « Graphiques » (la page s\'ouvre sur la « Vue d\'ensemble »).');
        $this->etape(93, 2, function () {
            $this->actingAs($this->dg);

            return $this->fichier($this->get(route('statistiques.nationales.export', ['format' => 'xlsx', 'annee' => 2027])), 'xlsx')
                .' ; '.$this->fichier($this->get(route('statistiques.nationales.export', ['format' => 'pdf', 'annee' => 2027])), 'pdf');
        });
    }
}
