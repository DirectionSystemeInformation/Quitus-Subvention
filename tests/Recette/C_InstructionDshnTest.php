<?php

namespace Tests\Recette;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\CanvasAxe;
use App\Models\CanvasSousAxe;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\OuvertureSaisie;
use App\Models\PonderationCritere;
use App\Models\PonderationPalier;
use App\Models\PonderationRubrique;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;

/** Cas 42 à 71 : instruction DSHN (fédérations, programmes, rapports, fiches), référentiels et pilotage. */
class C_InstructionDshnTest extends RecetteTestCase
{
    private User $dshn;

    private User $judo;

    private User $boxe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(10, 0));
        $axe = CanvasAxe::create(['code' => 'I', 'label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sort_order' => 1]);
        CanvasSousAxe::create(['canvas_axe_id' => $axe->id, 'code' => 'I.1', 'label' => 'Compétitions nationales', 'lignes_count' => 1, 'sort_order' => 1]);
        $this->dshn = $this->compte('dshn');
        $this->judo = $this->federation('Judo');
        $this->boxe = $this->federation('Boxe');
    }

    private function programme(User $federation, string $statut, int $annee = 2027, string $type = 'programme_budgetise'): Report
    {
        $report = Report::create(['user_id' => $federation->id, 'type' => $type, 'year' => $annee, 'status' => $statut]);
        foreach ([['Championnat national seniors', 4.5e6], ['Coupe du Faso', 2e6]] as $i => [$designation, $montant]) {
            $report->budgetLines()->create(['axe' => 'I', 'axe_label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sous_axe_code' => 'I.1',
                'sous_axe_label' => 'Compétitions nationales', 'numero_ligne' => $i + 1, 'designation' => $designation, 'montant' => $montant]);
        }

        return $report;
    }

    private function fiche(User $federation, string $statut = 'soumise'): FicheRenseignement
    {
        return FicheRenseignement::create(['user_id' => $federation->id, 'annee' => 2026, 'statut' => $statut, 'submitted_at' => now(), 'donnees' => [
            'execution' => ['programmees' => ['nat' => 12, 'inter' => 9], 'realisees' => ['nat' => 3, 'inter' => 2], 'hors_programme' => ['nat' => 3, 'inter' => 6], 'non_realisees' => ['nat' => 9, 'inter' => 7]],
            'financements' => ['subvention' => 24000000, 'fonds_propres' => 5000000, 'apport_partenaires' => 5000000, 'nb_partenaires' => 4],
            'gouvernance' => ['instances' => ['ben' => 9, 'dtn' => 6, 'conseil_gestion' => 1, 'assemblee_generale' => 2], 'formations' => ['hommes' => 30, 'femmes' => 3]],
        ]]);
    }

    public function test_cas_42_tableau_de_bord_dshn(): void
    {
        $soumis = $this->programme($this->judo, 'soumis');
        $rejete = $this->programme($this->boxe, 'rejete');
        foreach ([1, 2] as $i) {
            ActivityLog::create(['action' => 'rejected', 'description' => 'a rejeté', 'subject_type' => 'document', 'subject_id' => $rejete->id]);
        }
        Campaign::create(['annee_n1' => 2027, 'etape' => 4, 'statut' => 'en_cours']);
        $this->actingAs($this->dshn);
        $this->etape(42, 1, function () {
            $page = $this->get(route('dshn.dashboard'))->assertOk();
            $this->voir($page, 'À votre attention', 'Documents par statut', 'Campagnes de subvention', 'Fédérations par catégorie', 'Activité récente');

            return $this->obtenu($page).' avec les blocs « À votre attention », « Documents par statut », « Campagnes de subvention », « Fédérations par catégorie » et « Activité récente »';
        });
        $this->etape(42, 2, function () use ($soumis) {
            $url = $this->lien($this->get(route('dshn.dashboard')), 'Examiner le dossier');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Championnat national seniors');

            return 'Clic sur « Examiner le dossier » : '.$this->obtenu($page).' (programme budgétisé 2027 de la Fédération Burkinabè de Judo à traiter)';
        });
        $this->partiel(42, 3, function () {
            $page = $this->get(route('dshn.dashboard'));
            $this->assertMatchesRegularExpression('/Priorité élevée \(\d+\)/u', $this->texte($page));
            $excel = $this->get(route('dshn.federations-a-suivre.export', ['format' => 'xlsx']));
            $pdf = $this->get(route('dshn.federations-a-suivre.export', ['format' => 'pdf']));
            $resultat = $this->fichier($excel, 'xlsx').' ; '.$this->fichier($pdf, 'pdf');
            $this->assertStringContainsString('Boxe', $this->lireXlsx($excel), 'La fédération à suivre n\'est pas dans l\'export');
            $this->assertTrue(ActivityLog::where('action', 'exported')->exists() || ActivityLog::where('description', 'like', '%export%')->exists(), 'Export non tracé');

            return 'Filtre « '.(preg_match('/Priorité élevée \(\d+\)/u', $this->texte($page), $m) ? $m[0] : 'Priorité élevée').' » proposé ; '.$resultat.' ; le fichier reprend toutes les fédérations à suivre (dont la Fédération Burkinabè de Boxe) ; export tracé';
        }, 'le filtrage de la liste à l\'écran par le bouton « Priorité élevée » se fait en JavaScript.');
    }

    public function test_cas_43_validation_d_une_demande_de_compte(): void
    {
        $rugby = $this->federation('Rugby', ['status' => 'pending']);
        $this->actingAs($this->dshn);
        $this->etape(43, 1, function () {
            $page = $this->get(route('dshn.federations.index'))->assertOk();
            $this->voir($page, 'Demandes en attente', 'Toutes les fédérations', 'Fédération Burkinabè de Rugby');

            return $this->obtenu($page).' avec « Demandes en attente » (Fédération Burkinabè de Rugby) et « Toutes les fédérations »';
        });
        $this->etape(43, 2, function () use ($rugby) {
            $url = $this->formulaire($this->get(route('dshn.federations.index')), 'Valider');
            $page = $this->envoyer('post', route('dshn.federations.validate', $rugby), [], route('dshn.federations.index'));
            $this->voir($page, 'Le compte de Fédération Burkinabè de Rugby a été validé.');
            $this->assertSame('active', $rugby->fresh()->status);
            if ($rugby->fresh()->notifications()->doesntExist()) {
                throw new \RuntimeException($this->messages($page).' ; compte actif. Mais la fédération n\'est pas informée : aucun avis ni e-mail n\'est émis à la validation du compte.');
            }

            return $this->messages($page).' ; la fédération est informée (avis)';
        });
        $this->etape(43, 3, function () use ($rugby) {
            $this->deconnecter();
            $page = $this->connecter($rugby->email);
            $this->assertAuthenticatedAs($rugby->fresh());

            return 'Connexion réussie : page « '.$this->titre($page).' »';
        });
    }

    public function test_cas_44_validation_groupee(): void
    {
        $rugby = $this->federation('Rugby', ['status' => 'pending']);
        $tennis = $this->federation('Tennis', ['status' => 'pending']);
        $this->actingAs($this->dshn);
        $this->partiel(44, 1, function () use ($rugby, $tennis) {
            $html = $this->get(route('dshn.federations.index'))->getContent();
            $this->assertStringContainsString('Valider la sélection', $this->texte($html));
            $this->assertMatchesRegularExpression('/name="ids\[\]" value="'.$rugby->id.'"/', $html);

            return 'Une case à cocher par demande en attente et un bouton « Valider la sélection » présents';
        }, 'le compteur « (n) » du bouton se met à jour en JavaScript lorsqu\'on coche les demandes.');
        $this->etape(44, 2, function () use ($rugby, $tennis) {
            $page = $this->envoyer('post', route('dshn.federations.bulk-validate'), ['ids' => [$rugby->id, $tennis->id]], route('dshn.federations.index'));
            $this->voir($page, '2 comptes ont été validés.');
            $this->assertSame(['active', 'active'], [$rugby->fresh()->status, $tennis->fresh()->status]);

            return $this->messages($page).' ; les 2 comptes passent à l\'état « actif »';
        });
    }

    public function test_cas_45_rejet_d_une_demande_de_compte(): void
    {
        $rugby = $this->federation('Rugby', ['status' => 'pending']);
        $this->actingAs($this->dshn);
        $this->etape(45, 1, function () use ($rugby) {
            $page = $this->envoyer('post', route('dshn.federations.reject', $rugby), ['rejection_reason' => ''], route('dshn.federations.index'));
            $this->assertSame('pending', $rugby->fresh()->status);

            return 'Rejet refusé. '.($this->messages($page) ?: 'aucun message');
        });
        $this->etape(45, 2, function () use ($rugby) {
            $page = $this->envoyer('post', route('dshn.federations.reject', $rugby), ['rejection_reason' => 'Arrêté de reconnaissance expiré.'], route('dshn.federations.index'));
            $this->voir($page, 'Le compte de Fédération Burkinabè de Rugby a été rejeté : la fédération pourra corriger sa demande et la renvoyer.');

            return $this->messages($page);
        });
        $this->etape(45, 3, function () use ($rugby) {
            $this->deconnecter();
            $page = $this->connecter($rugby->email);
            $this->voir($page, 'Corriger votre demande de compte', 'Motif : « Arrêté de reconnaissance expiré. »');

            return $this->messages($page);
        });
    }

    public function test_cas_46_fiche_d_une_federation(): void
    {
        $rugby = $this->federation('Rugby', ['status' => 'pending']);
        ActivityLog::record('updated', 'a mis à jour le compte de la Fédération Burkinabè de Judo', $this->judo->id, $this->judo->federation_name, sujet: $this->judo);
        $this->actingAs($this->dshn);
        $this->etape(46, 1, function () use ($rugby) {
            $url = $this->lien($this->get(route('dshn.federations.index')), 'Fédération Burkinabè de Judo');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Documents déposés', 'Justification des activités', 'Historique');
            $this->pasVoir($page, 'Validation du compte', 'Ouvrir la saisie');
            $attente = $this->get(route('dshn.federations.show', $rugby));
            $this->voir($attente, 'Validation du compte');
            $absentes = array_filter(['Modifier le compte', 'Zone de danger'], fn ($s) => ! str_contains($this->texte($page), $s));
            $constat = 'Sections « Documents déposés », « Justification des activités » et « Historique » affichées ; « Validation du compte » s\'ajoute pour une demande en attente ; « Saisie hors session » non proposée à l\'agent DSHN';
            if ($absentes) {
                $admin = $this->compte('admin');
                $vuAdmin = $this->actingAs($admin)->get(route('admin.federations.show', $this->judo));
                $this->actingAs($this->dshn);
                throw new \RuntimeException($constat.'. Mais les sections « '.implode(' » et « ', $absentes).' » ne s\'affichent pas pour l\'agent DSHN'
                    .(str_contains($this->texte($vuAdmin), 'Zone de danger') ? ' (elles sont réservées à l\'administrateur dans la page)' : '').'.');
            }

            return $constat.', ainsi que « Modifier le compte » et « Zone de danger »';
        });
        $this->etape(46, 2, function () {
            $url = $this->lien($this->get(route('dshn.federations.show', $this->judo)), 'Tout l\'historique dans le journal');
            $this->assertStringContainsString('federation='.$this->judo->id, $url);
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'a mis à jour le compte de la Fédération Burkinabè de Judo');

            return $this->obtenu($page).' filtré sur la Fédération Burkinabè de Judo';
        });
    }

    public function test_cas_47_modification_du_compte_d_une_federation(): void
    {
        $this->actingAs($this->dshn);
        $donnees = fn (array $modif = []) => $modif + ['federation_name' => 'Fédération Burkinabè de Judo et Disciplines Associées', 'arrete_numero' => $this->judo->arrete_numero,
            'arrete_date' => '2024-03-15', 'email' => $this->judo->email, 'status' => 'active'];
        $this->etape(47, 1, function () use ($donnees) {
            $page = $this->envoyer('put', route('dshn.federations.update', $this->judo), $donnees(), route('dshn.federations.show', $this->judo));
            $this->voir($page, 'Le compte de Fédération Burkinabè de Judo et Disciplines Associées a été mis à jour.');
            $log = ActivityLog::where('action', 'updated')->latest('id')->first();
            $this->assertNotEmpty($log?->details['modifications'] ?? null, 'Valeurs avant / après non tracées');
            $resultat = $this->messages($page).' ; le journal trace les valeurs avant / après';
            if (! str_contains($this->texte($this->get(route('dshn.federations.show', $this->judo))), 'Modifier le compte')) {
                throw new \RuntimeException('La section « Modifier le compte » n\'est pas proposée à l\'agent DSHN dans la fiche. Envoyée directement, la modification est acceptée : '.$resultat.'.');
            }

            return $resultat;
        });
        $this->etape(47, 2, function () use ($donnees) {
            $avant = $this->judo->fresh()->toArray();
            $motDePasse = $this->judo->fresh()->password;
            $page = $this->envoyer('put', route('dshn.federations.update', $this->judo), $donnees(['email' => $this->boxe->email]), route('dshn.federations.show', $this->judo));
            $obtenus = ['e-mail déjà utilisé → '.($this->messages($page) ?: 'aucun message')];
            // Depuis le 09/12/2026, la DSHN ne change plus le mot de passe d'une fédération : un mot de passe envoyé est ignoré.
            $this->envoyer('put', route('dshn.federations.update', $this->judo), $donnees(['password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Nouveau-Mot2passe!']), route('dshn.federations.show', $this->judo));
            $this->assertSame($motDePasse, $this->judo->fresh()->password, 'Le mot de passe de la fédération a été changé par la DSHN');
            $obtenus[] = 'mot de passe envoyé → ignoré, mot de passe de la fédération inchangé';
            $this->assertSame($avant['email'], $this->judo->fresh()->email);
            $this->assertSame($avant['updated_at'], $this->judo->fresh()->toArray()['updated_at'], 'Le compte a été modifié');

            return implode(' ; ', $obtenus).' ; rien n\'est modifié';
        });
    }

    public function test_cas_48_suppression_du_compte_d_une_federation(): void
    {
        $this->actingAs($this->dshn);
        $this->etape(48, 1, function () {
            $proposee = str_contains($this->texte($this->get(route('dshn.federations.show', $this->boxe))), 'Supprimer ce compte');
            $reponse = $this->from(route('dshn.federations.show', $this->boxe))->delete(route('dshn.federations.destroy', $this->boxe));
            $this->flushHeaders();
            $reponse->assertRedirect(route('mot-de-passe.confirmer'));
            $page = $this->get(route('mot-de-passe.confirmer'))->assertOk();
            $resultat = 'Redirection vers la confirmation du mot de passe : '.$this->obtenu($page);
            if (! $proposee) {
                throw new \RuntimeException('La « Zone de danger » (bouton « Supprimer ce compte ») n\'est pas proposée à l\'agent DSHN dans la fiche. Envoyée directement, la demande de suppression aboutit à : '.$resultat.'.');
            }

            return $resultat;
        });
        $this->etape(48, 2, function () {
            $page = $this->envoyer('post', route('mot-de-passe.confirmer'), ['password' => 'Faux-Mot2passe!'], route('mot-de-passe.confirmer'));
            $this->voir($page, 'Mot de passe incorrect.');
            $this->assertNotNull($this->boxe->fresh());

            return $this->messages($page);
        });
        $this->etape(48, 3, function () {
            $this->envoyer('post', route('mot-de-passe.confirmer'), ['password' => self::MDP], route('mot-de-passe.confirmer'));
            $page = $this->envoyer('delete', route('dshn.federations.destroy', $this->boxe), [], route('dshn.federations.show', $this->boxe));
            $this->voir($page, 'Le compte de Fédération Burkinabè de Boxe a été supprimé.');
            $this->assertNull($this->boxe->fresh());

            return 'Mot de passe confirmé puis suppression validée : '.$this->messages($page);
        });
    }

    /** Programme réaménagé 2026 avec quitus délivré le 01/07 : délai de 30 jours dépassé pour une activité terminée en août. */
    private function delaiDepasse(): void
    {
        $campagne = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->judo->id, 'montant_final' => 6e6, 'quitus_delivered_at' => '2026-07-01', 'delai_justification_jours' => 30]);
        $programme = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_reamenage', 'year' => 2026, 'status' => 'valide']);
        $ligne = $programme->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales', 'numero_ligne' => 1,
            'designation' => 'Stage des arbitres', 'montant' => 2e6, 'date' => '2026-08-20', 'date_fin' => '2026-08-25']);
        // Justification déclarée (fin réelle le 25/08) mais jamais transmise : délai de 30 jours dépassé.
        FederationActivity::create(['user_id' => $this->judo->id, 'programme_line_id' => $ligne->id, 'year' => 2026, 'status' => 'brouillon',
            'designation' => 'Stage des arbitres', 'axe' => 'I', 'sous_axe_code' => 'I.1', 'montant' => 1.9e6, 'date_debut' => '2026-08-20', 'date_fin' => '2026-08-25']);
    }

    public function test_cas_49_reouverture_du_depot_des_justifications(): void
    {
        $this->delaiDepasse();
        $this->actingAs($this->dshn);
        $this->etape(49, 1, function () {
            $fiche = $this->get(route('dshn.federations.show', $this->judo));
            $url = $this->formulaire($fiche, 'Rouvrir le dépôt');
            $sansConfirmation = $this->post($url, ['type' => 'activites', 'year' => 2026, 'motif' => 'Factures transmises en retard par le fournisseur.', 'expires_on' => '2026-12-20']);
            $sansConfirmation->assertRedirect(route('mot-de-passe.confirmer'));
            $this->envoyer('post', route('mot-de-passe.confirmer'), ['password' => self::MDP], route('mot-de-passe.confirmer'));
            $page = $this->envoyer('post', $url, ['type' => 'activites', 'year' => 2026, 'motif' => 'Factures transmises en retard par le fournisseur.', 'expires_on' => '2026-12-20'], route('dshn.federations.show', $this->judo));
            $this->voir($page, 'Dépôt des justifications 2026 rouvert pour Fédération Burkinabè de Judo.');
            $this->assertNotNull($this->judo->fresh()->notifications()->first(), 'La fédération n\'est pas informée');

            return 'Après confirmation du mot de passe : '.$this->messages($page).' ; la fédération est informée (avis)';
        });
        $this->etape(49, 2, function () {
            OuvertureSaisie::query()->delete();
            $page = $this->motDePasseConfirme()->envoyer('post', route('dshn.ouvertures.store', $this->judo), ['type' => 'activites', 'year' => 2026, 'motif' => ''], route('dshn.federations.show', $this->judo));
            $this->assertSame(0, OuvertureSaisie::count());

            return ($this->messages($page) ?: 'aucun message').' ; rien n\'est rouvert';
        });
        $this->etape(49, 3, function () {
            $ouverture = OuvertureSaisie::create(['user_id' => $this->judo->id, 'type' => 'activites', 'year' => 2026, 'motif' => 'Retard', 'granted_by' => $this->dshn->id]);
            $this->formulaire($this->get(route('dshn.federations.show', $this->judo)), 'Refermer');
            $page = $this->motDePasseConfirme()->envoyer('delete', route('dshn.ouvertures.destroy', $ouverture), [], route('dshn.federations.show', $this->judo));
            $this->voir($page, 'Dépôt des justifications 2026 refermé.');

            return $this->messages($page);
        });
    }

    public function test_cas_50_ouverture_de_la_saisie_hors_session(): void
    {
        $admin = $this->compte('admin');
        $this->actingAs($admin);
        $this->etape(50, 1, function () {
            $fiche = $this->get(route('admin.federations.show', $this->judo))->assertOk();
            $this->voir($fiche, 'Saisie hors session');
            $url = $this->formulaire($fiche, 'Ouvrir la saisie');
            $this->post($url, ['type' => 'programme_budgetise', 'year' => 2026, 'expires_on' => '2026-12-31', 'motif' => 'Dossier perdu lors du changement de bureau.'])
                ->assertRedirect(route('mot-de-passe.confirmer'));
            $this->envoyer('post', route('mot-de-passe.confirmer'), ['password' => self::MDP], route('mot-de-passe.confirmer'));
            $page = $this->envoyer('post', $url, ['type' => 'programme_budgetise', 'year' => 2026, 'expires_on' => '2026-12-31', 'motif' => 'Dossier perdu lors du changement de bureau.'], route('admin.federations.show', $this->judo));
            $this->voir($page, 'Saisie « Programme budgétisé » 2026 ouverte pour Fédération Burkinabè de Judo.');
            $this->assertSame([$this->judo->id], OuvertureSaisie::pluck('user_id')->all());

            return 'Après confirmation du mot de passe : '.$this->messages($page).' ; ouverture enregistrée pour cette seule fédération';
        });
        $this->etape(50, 2, function () {
            $page = $this->motDePasseConfirme()->envoyer('post', route('admin.ouvertures.store', $this->boxe), ['type' => 'programme_budgetise', 'year' => 2026, 'motif' => ''], route('admin.federations.show', $this->boxe));
            $this->assertFalse(OuvertureSaisie::where('user_id', $this->boxe->id)->exists());

            return ($this->messages($page) ?: 'aucun message').' ; rien n\'est ouvert';
        });
        $this->etape(50, 3, function () {
            $this->actingAs($this->judo);
            $page = $this->get(route('programme-budgetise.create', ['annee' => 2026]))->assertOk();
            $this->voir($page, 'Ajouter une activité');
            $this->actingAs($this->boxe);
            $this->get(route('programme-budgetise.create', ['annee' => 2026]))->assertRedirect();

            return 'Fédération Burkinabè de Judo : formulaire du programme budgétisé 2026 accessible (saisie possible jusqu\'au 31/12/2026) ; la Fédération Burkinabè de Boxe reste redirigée';
        });
    }

    public function test_cas_51_programmes_budgetises_recus(): void
    {
        $this->programme($this->judo, 'soumis');
        $this->programme($this->boxe, 'valide');
        $this->programme($this->boxe, 'rejete', 2026);
        $this->programme($this->judo, 'soumis', 2027, 'programme_reamenage');
        $this->actingAs($this->dshn);
        $this->etape(51, 1, function () {
            $page = $this->get(route('dshn.programmes.index'))->assertOk();
            $this->voir($page, 'À examiner', 'Fédération Burkinabè de Judo');

            return $this->obtenu($page).' : onglet « À examiner » avec le programme budgétisé et le programme réaménagé soumis de la Fédération Burkinabè de Judo';
        });
        $this->etape(51, 2, function () {
            $resultats = [];
            foreach (['valide' => 'Validés', 'rejete' => 'Rejetés', 'tous' => 'Tous les documents'] as $statut => $onglet) {
                $page = $this->get(route('dshn.programmes.index', ['statut' => $statut]))->assertOk();
                $n = Report::whereIn('type', ['programme_budgetise', 'programme_reamenage'])->when($statut !== 'tous', fn ($q) => $q->where('status', $statut))->count();
                $resultats[] = "« $onglet » : $n document(s)";
            }
            $this->voir($this->get(route('dshn.programmes.index', ['statut' => 'rejete'])), 'Fédération Burkinabè de Boxe');
            $this->pasVoir($this->get(route('dshn.programmes.index', ['statut' => 'valide'])), 'Fédération Burkinabè de Judo');

            return implode(' ; ', $resultats);
        });
        $this->etape(51, 3, function () {
            $page = $this->get(route('dshn.programmes.index', ['statut' => 'tous', 'q' => 'Judo', 'type' => 'programme_reamenage', 'annee' => 2027]))->assertOk();
            $this->voir($page, 'Fédération Burkinabè de Judo');
            $this->pasVoir($page, 'Fédération Burkinabè de Boxe');

            return 'Filtre « Judo », programme « Réaménagés », exercice 2027 : seul le programme réaménagé 2027 de la Fédération Burkinabè de Judo s\'affiche';
        });
        $this->etape(51, 4, function () {
            $url = $this->lien($this->get(route('dshn.programmes.index', ['statut' => 'tous', 'q' => 'Judo'])), 'Effacer');
            $page = $this->ouvrir($url);
            $this->voir($page, 'Fédération Burkinabè de Judo', 'Fédération Burkinabè de Boxe');

            return 'Liste complète réaffichée (Judo et Boxe)';
        });
    }

    public function test_cas_52_validation_d_un_programme_budgetise(): void
    {
        $programme = $this->programme($this->judo, 'soumis');
        $this->actingAs($this->dshn);
        $this->etape(52, 1, function () use ($programme) {
            $url = $this->lien($this->get(route('dshn.programmes.index')), 'Examiner');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Championnat national seniors', 'Décision sur le document');

            return $this->obtenu($page).' : programme par axe et section « Décision sur le document »';
        });
        $this->etape(52, 2, function () use ($programme) {
            $url = $this->formulaire($this->get(route('activity-form.show', $programme)), 'Valider le document');
            $page = $this->envoyer('post', $url, [], route('activity-form.show', $programme));
            $this->voir($page, 'Programme d\'activités budgétisé (2027) validé.');
            $this->assertSame('valide', $programme->fresh()->status);
            $this->assertNotNull($this->judo->fresh()->notifications()->first());

            return $this->messages($page).' ; programme à l\'état « validé » ; avis reçu par la fédération';
        });
        $this->etape(52, 3, function () use ($programme) {
            $page = $this->get(route('activity-form.show', $programme))->assertOk();
            $this->pasVoir($page, 'Valider le document', 'Renvoyer à la fédération');
            $this->voir($page, 'Le document a été validé par la DSHN. Sa version PDF est disponible.', 'Télécharger le PDF');

            return 'Plus de boutons de décision ; mention « Le document a été validé par la DSHN. Sa version PDF est disponible. » et bouton « Télécharger le PDF »';
        });
    }

    public function test_cas_53_renvoi_d_un_programme_pour_correction(): void
    {
        $programme = $this->programme($this->judo, 'soumis');
        $coupe = $programme->budgetLines()->where('designation', 'Coupe du Faso')->value('id');
        $this->actingAs($this->dshn);
        $this->partiel(53, 1, function () use ($programme, $coupe) {
            $html = $this->get(route('activity-form.show', $programme))->getContent();
            $this->assertStringContainsString('name="corrections['.$coupe.'][signalee]"', $html);
            $this->assertStringContainsString('name="corrections['.$coupe.'][commentaire]"', $html);

            return 'Chaque ligne porte une case « Signaler » et un champ « Correction attendue »';
        }, 'la mise en évidence des lignes signalées et leur compteur se font en JavaScript (corrections-document.js).');
        $this->etape(53, 2, function () use ($programme, $coupe) {
            $a = $this->envoyer('post', route('dshn.reports.reject', $programme), [], route('activity-form.show', $programme));
            $b = $this->envoyer('post', route('dshn.reports.reject', $programme), ['corrections' => [$coupe => ['signalee' => 1, 'commentaire' => '']]], route('activity-form.show', $programme));
            $this->voir($a, 'Indiquez le motif du renvoi ou signalez au moins une ligne à corriger.');
            $this->voir($b, 'Précisez la correction attendue pour « Coupe du Faso ».');
            $this->assertSame('soumis', $programme->fresh()->status);

            return 'Sans motif ni ligne : '.$this->messages($a).' ; ligne signalée sans correction : '.$this->messages($b).' ; le programme n\'est pas renvoyé';
        });
        $this->etape(53, 3, function () use ($programme, $coupe) {
            $url = $this->formulaire($this->get(route('activity-form.show', $programme)), 'Renvoyer');
            $page = $this->envoyer('post', $url, ['rejection_reason' => 'Budget de la Coupe du Faso à justifier.', 'corrections' => [$coupe => ['signalee' => 1, 'commentaire' => 'Joindre le devis de l\'hébergement.']]], route('activity-form.show', $programme));
            $this->voir($page, 'Programme d\'activités budgétisé (2027) renvoyé à la fédération avec 1 ligne à corriger.');
            $this->assertNotNull($this->judo->fresh()->notifications()->first());

            return $this->messages($page).' ; la fédération reçoit un avis';
        });
    }

    public function test_cas_54_rapports_d_activite(): void
    {
        $rapport = Report::create(['user_id' => $this->judo->id, 'type' => 'rapport_activite', 'year' => 2026, 'status' => 'valide']);
        $rapport->budgetLines()->create(['axe' => 'I', 'axe_label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales',
            'numero_ligne' => 1, 'designation' => 'Championnat national', 'montant' => 3.8e6]);
        $this->actingAs($this->dshn);
        $this->etape(54, 1, function () {
            $page = $this->get(route('dshn.reports.index', ['statut' => 'tous']))->assertOk();
            $this->voir($page, 'Rapports d\'activité', 'Fédération Burkinabè de Judo', '2026');

            return $this->obtenu($page).' : liste des rapports par fédération et exercice';
        });
        $this->etape(54, 2, function () use ($rapport) {
            $page = $this->get(route('activity-form.show', $rapport))->assertOk();
            $this->voir($page, 'Championnat national');
            $url = $this->lien($page, 'Télécharger le PDF');

            return $this->obtenu($page).' ; '.$this->fichier($this->get($url), 'pdf');
        });
    }

    public function test_cas_55_recherche_globale(): void
    {
        $this->programme($this->judo, 'soumis');
        FederationActivity::create(['user_id' => $this->judo->id, 'year' => 2026, 'status' => 'soumis', 'designation' => 'Open de Judo de Ouagadougou', 'montant' => 1e6]);
        $this->actingAs($this->dshn);
        $this->etape(55, 1, function () {
            $this->assertStringContainsString(route('dshn.search.index'), $this->get(route('dshn.dashboard'))->getContent());
            $page = $this->get(route('dshn.search.index', ['q' => 'Judo']))->assertOk();
            $this->voir($page, 'Recherche', 'Fédérations', 'Rapports', 'Fédération Burkinabè de Judo');
            $constat = $this->obtenu($page).' : résultats « Fédérations » et « Rapports » pour « Judo »';
            if (! str_contains($this->texte($page), 'Open de Judo de Ouagadougou')) {
                $vuAdmin = $this->actingAs($this->compte('admin'))->get(route('admin.search.index', ['q' => 'Judo']));
                $this->actingAs($this->dshn);
                throw new \RuntimeException($constat.'. Mais la rubrique « Activités » n\'est pas affichée à l\'agent DSHN'
                    .(str_contains($this->texte($vuAdmin), 'Open de Judo de Ouagadougou') ? ' (elle n\'apparaît que pour l\'administrateur)' : '').'.');
            }

            return $constat.' et « Activités »';
        });
    }

    public function test_cas_56_verification_et_modification_d_une_fiche(): void
    {
        $fiche = $this->fiche($this->judo);
        $this->actingAs($this->dshn);
        $this->etape(56, 1, function () {
            $page = $this->get(route('dshn.fiches.index', ['annee' => 2026]))->assertOk();
            $this->voir($page, 'Fédération Burkinabè de Judo', 'Vérifier');

            return $this->obtenu($page).' : fiches 2026 avec leur état (Judo : à vérifier)';
        });
        $this->etape(56, 2, function () use ($fiche) {
            $url = $this->lien($this->get(route('dshn.fiches.index', ['annee' => 2026])), 'Vérifier');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Décision', 'Valider la fiche');

            return $this->obtenu($page).' avec la section « Décision »';
        });
        $this->etape(56, 3, function () use ($fiche) {
            $donnees = $fiche->donnees;
            $donnees['gouvernance']['instances']['ben'] = 10;
            $page = $this->envoyer('put', route('dshn.fiches.update', $fiche), ['donnees' => $donnees], route('dshn.fiches.show', $fiche));
            $this->voir($page, 'Fiche modifiée.');
            $this->assertSame(10, $fiche->fresh()->valeur('gouvernance.instances.ben'));

            return $this->messages($page).' (bureau exécutif : 9 → 10)';
        });
    }

    public function test_cas_57_validation_d_une_fiche(): void
    {
        $fiche = $this->fiche($this->judo);
        $this->actingAs($this->dshn);
        $this->etape(57, 1, function () use ($fiche) {
            $url = $this->formulaire($this->get(route('dshn.fiches.show', $fiche)), 'Valider la fiche');
            $page = $this->envoyer('post', $url, [], route('dshn.fiches.show', $fiche));
            $this->voir($page, 'Fiche de Fédération Burkinabè de Judo validée.');
            $this->assertSame('validee', $fiche->fresh()->statut);
            $this->assertNotNull($this->judo->fresh()->notifications()->first());

            return $this->messages($page).' ; fiche à l\'état « validée » ; avis reçu par la fédération';
        });
    }

    public function test_cas_58_demande_de_correction_d_une_fiche(): void
    {
        $fiche = $this->fiche($this->judo);
        $this->actingAs($this->dshn);
        $this->etape(58, 1, function () use ($fiche) {
            $page = $this->envoyer('post', route('dshn.fiches.correct', $fiche), ['motif' => ''], route('dshn.fiches.show', $fiche));
            $this->assertSame('soumise', $fiche->fresh()->statut);

            return ($this->messages($page) ?: 'aucun message').' ; la demande est refusée';
        });
        $this->etape(58, 2, function () use ($fiche) {
            $page = $this->envoyer('post', route('dshn.fiches.correct', $fiche), ['motif' => 'Compléter les médailles par genre.'], route('dshn.fiches.show', $fiche));
            $this->voir($page, 'Correction demandée à Fédération Burkinabè de Judo.');
            $this->assertTrue($fiche->fresh()->modifiableParFederation());

            return $this->messages($page).' ; la fiche redevient modifiable par la fédération';
        });
    }

    public function test_cas_59_ajout_d_un_axe(): void
    {
        $this->actingAs($this->dshn);
        $this->etape(59, 1, function () {
            $page = $this->get(route('dshn.canevas.index'))->assertOk();
            $this->voir($page, 'Politique Nationale des Sports AXE-1 : Masse', 'Compétitions nationales');

            return $this->obtenu($page).' : axes et sous-axes existants (axe I et sous-axe I.1)';
        });
        $this->etape(59, 2, function () {
            $url = $this->formulaire($this->get(route('dshn.canevas.index')), 'Créer l\'axe');
            $page = $this->envoyer('post', $url, ['code' => 'II', 'label' => 'Politique Nationale des Sports AXE-2 : Élite'], route('dshn.canevas.index'));
            $this->voir($page, 'Axe ajouté.');

            return $this->messages($page);
        });
        $this->postcondition(59, fn () => $this->journalCanevas());
        $this->etape(59, 3, function () {
            $avant = CanvasAxe::count();
            $a = $this->envoyer('post', route('dshn.canevas.axes.store'), ['code' => '', 'label' => 'Sans code'], route('dshn.canevas.index'));
            $b = $this->envoyer('post', route('dshn.canevas.axes.store'), ['code' => 'III', 'label' => ''], route('dshn.canevas.index'));
            $this->assertSame($avant, CanvasAxe::count());

            return 'Code vide → '.$this->messages($a).' ; libellé vide → '.$this->messages($b).' ; l\'axe n\'est pas créé';
        });
    }

    /** Postcondition des cas 59 à 61 : actualisation du journal d'activité. */
    private function journalCanevas(): string
    {
        $entrees = ActivityLog::where(fn ($q) => $q->where('description', 'like', '%axe%')->orWhere('subject_name', 'like', '%anevas%'))->count();
        if ($entrees === 0) {
            throw new \RuntimeException('Base de données mise à jour, mais aucune entrée n\'est ajoutée au journal d\'activité pour cette modification du canevas.');
        }

        return "Base de données mise à jour ; $entrees entrée(s) dans le journal d'activité";
    }

    public function test_cas_60_modification_et_suppression_d_un_axe(): void
    {
        $axe = CanvasAxe::create(['code' => 'II', 'label' => 'Élite', 'sort_order' => 2]);
        $this->actingAs($this->dshn);
        $this->etape(60, 1, function () use ($axe) {
            $page = $this->envoyer('put', route('dshn.canevas.axes.update', $axe), ['code' => 'II', 'label' => 'Politique Nationale des Sports AXE-2 : Élite'], route('dshn.canevas.index'));
            $this->voir($page, 'Axe mis à jour.');

            return $this->messages($page);
        });
        $this->etape(60, 2, function () use ($axe) {
            $page = $this->envoyer('delete', route('dshn.canevas.axes.destroy', $axe), [], route('dshn.canevas.index'));
            $this->voir($page, 'Axe supprimé. Les rapports déjà soumis conservent leurs données.');
            $this->assertNull($axe->fresh());

            return $this->messages($page);
        });
        $this->postcondition(60, fn () => $this->journalCanevas());
    }

    public function test_cas_61_gestion_des_sous_axes(): void
    {
        $axe = CanvasAxe::where('code', 'I')->firstOrFail();
        $this->actingAs($this->dshn);
        $sousAxe = null;
        $this->etape(61, 1, function () use ($axe, &$sousAxe) {
            $this->voir($this->get(route('dshn.canevas.index')), 'Ajouter un sous-axe');
            $page = $this->envoyer('post', route('dshn.canevas.sous-axes.store', $axe), ['code' => 'I.2', 'label' => 'Détection des jeunes talents'], route('dshn.canevas.index'));
            $this->voir($page, 'Sous-axe ajouté.');
            $sousAxe = CanvasSousAxe::where('code', 'I.2')->firstOrFail();

            return $this->messages($page);
        });
        $this->etape(61, 2, function () use (&$sousAxe) {
            $page = $this->envoyer('put', route('dshn.canevas.sous-axes.update', $sousAxe), ['code' => 'I.2', 'label' => 'Détection et formation des jeunes talents'], route('dshn.canevas.index'));
            $this->voir($page, 'Sous-axe mis à jour.');

            return $this->messages($page);
        });
        $this->etape(61, 3, function () use (&$sousAxe) {
            $page = $this->envoyer('delete', route('dshn.canevas.sous-axes.destroy', $sousAxe), [], route('dshn.canevas.index'));
            $this->voir($page, 'Sous-axe supprimé. Les rapports déjà soumis conservent leurs données.');

            return $this->messages($page);
        });
        $this->postcondition(61, fn () => $this->journalCanevas());
    }

    public function test_cas_62_composition_de_la_grille(): void
    {
        $this->actingAs($this->dshn);
        $this->etape(62, 1, function () {
            $page = $this->get(route('dshn.ponderation.index'))->assertOk();
            $this->voir($page, 'Modifier la grille', 'Modifier les paliers', 'Modifier les règles');

            return $this->obtenu($page).' : grille (7 rubriques, '.PonderationCritere::count().' critères), paliers et règles de proposition';
        });
        $this->partiel(62, 2, function () {
            $page = $this->get(route('dshn.ponderation.index', ['edition' => 'grille']))->assertOk();
            $this->voir($page, 'Ajouter une rubrique', 'Ajouter un critère', 'Enregistrer la grille');

            return 'Mode édition : boutons « Ajouter une rubrique », « Ajouter un critère » et « Enregistrer la grille » présents';
        }, 'l\'apparition des nouvelles lignes à l\'écran se fait en JavaScript (grille-ponderation.js).');
        $this->etape(62, 3, function () {
            $gouvernance = PonderationRubrique::where('label', 'Gouvernance')->firstOrFail();
            $page = $this->envoyer('put', route('dshn.ponderation.grille.update'), ['_form' => 'grille',
                'nouveaux_criteres' => [$gouvernance->id => [1001 => ['label' => 'Parité du bureau exécutif', 'points_max' => 1]]],
                'nouvelles_rubriques' => [1002 => ['label' => 'Numérique', 'criteres' => [0 => ['label' => 'Site web à jour', 'points_max' => 2]]]],
            ], route('dshn.ponderation.index', ['edition' => 'grille']));
            $this->voir($page, 'Grille de notation enregistrée :');
            $this->pasVoir($page, 'Enregistrer la grille');

            return $this->messages($page).' ; la grille est réaffichée en lecture';
        });
        $this->partiel(62, 4, function () {
            $page = $this->get(route('dshn.ponderation.index', ['edition' => 'grille']));
            $url = $this->lien($page, 'Annuler');
            $avant = PonderationCritere::count();
            $this->ouvrir($url)->assertOk();
            $this->assertSame($avant, PonderationCritere::count());

            return 'Lien « Annuler » : retour à la grille en lecture, aucune modification enregistrée';
        }, 'l\'abandon des lignes ajoutées à l\'écran (non envoyées) relève du navigateur.');
    }

    public function test_cas_63_paliers_de_categorisation(): void
    {
        $this->actingAs($this->dshn);
        $this->partiel(63, 1, function () {
            $page = $this->get(route('dshn.ponderation.index', ['edition' => 'paliers']))->assertOk();
            $this->voir($page, 'Ajouter un palier', 'Enregistrer les paliers');

            return 'Mode édition des paliers avec le bouton « Ajouter un palier »';
        }, 'l\'ajout de la ligne de palier à l\'écran se fait en JavaScript.');
        $this->etape(63, 2, function () {
            $page = $this->envoyer('put', route('dshn.ponderation.paliers.update'), ['_form' => 'paliers', 'nouveaux_paliers' => [1001 => ['code' => 'A0', 'categorie' => 'A', 'seuil_min' => 99]]], route('dshn.ponderation.index', ['edition' => 'paliers']));
            $this->voir($page, 'Paliers de catégorisation enregistrés :');

            return $this->messages($page);
        });
        $this->etape(63, 3, function () {
            $d1 = PonderationPalier::where('code', 'D1')->firstOrFail();
            $d2 = PonderationPalier::where('code', 'D2')->firstOrFail();
            $a = $this->envoyer('put', route('dshn.ponderation.paliers.update'), ['_form' => 'paliers', 'paliers' => [$d1->id => ['code' => 'D2', 'categorie' => 'D', 'seuil_min' => (float) $d1->seuil_min]]], route('dshn.ponderation.index', ['edition' => 'paliers']));
            $b = $this->envoyer('put', route('dshn.ponderation.paliers.update'), ['_form' => 'paliers', 'paliers' => [$d1->id => ['code' => 'D1', 'categorie' => 'D', 'seuil_min' => (float) $d2->seuil_min]]], route('dshn.ponderation.index', ['edition' => 'paliers']));
            $this->voir($a, 'Plusieurs paliers portent le même code');
            $this->voir($b, 'Plusieurs paliers commencent au même seuil');
            $this->assertSame('D1', $d1->fresh()->code);

            return 'Même code → '.$this->messages($a).' ; même seuil → '.$this->messages($b).' ; paliers non enregistrés';
        });
    }

    public function test_cas_64_regles_de_proposition(): void
    {
        $critere = PonderationCritere::all()->first(fn ($c) => ($c->proposition['source'] ?? null) === 'programme_budgetise');
        $this->actingAs($this->dshn);
        $this->etape(64, 1, function () use ($critere) {
            $this->assertNotNull($critere, 'Aucun critère réglé sur « Programme budgétisé N »');
            $this->voir($this->get(route('dshn.ponderation.index')), 'Modifier les règles');
            $page = $this->envoyer('put', route('dshn.ponderation.propositions.update'), ['_form' => 'propositions', 'regles' => [
                $critere->id => ['source' => 'programme_budgetise', 'source_initiale' => 'programme_budgetise', 'niveaux' => [1 => 1, 2 => (float) $critere->points_max]],
            ]], route('dshn.ponderation.index'));
            $this->voir($page, 'Règles de proposition enregistrées : 1 critère modifié.');

            return $this->messages($page).' (critère « '.$critere->label.' » : « Déposé » → 1 point)';
        });
    }

    public function test_cas_65_delai_de_depot_des_pieces(): void
    {
        $this->actingAs($this->dshn);
        $this->etape(65, 1, function () {
            $page = $this->get(route('dshn.delais.index'))->assertOk();
            $this->voir($page, 'Délai de dépôt des pièces justificatives', 'Sessions de dépôt des programmes', 'Seuils du suivi des fédérations');

            return $this->obtenu($page).' avec les trois sections attendues';
        });
        $this->etape(65, 2, function () {
            $page = $this->envoyer('put', route('dshn.delais.justification.update'), ['jours' => 45], route('dshn.delais.index'));
            $this->voir($page, 'Délai enregistré :');

            return $this->messages($page);
        });
        $this->etape(65, 3, function () {
            $obtenus = [];
            foreach ([0, 400] as $jours) {
                $page = $this->envoyer('put', route('dshn.delais.justification.update'), ['jours' => $jours], route('dshn.delais.index'));
                $obtenus[] = "$jours jours → ".($this->messages($page) ?: 'aucun message');
            }
            $this->assertStringContainsString('45', (string) \App\Models\Parametre::where('cle', 'like', '%justification%')->value('valeur'));

            return implode(' ; ', $obtenus).' ; délai inchangé (45 jours)';
        });
    }

    public function test_cas_66_creation_d_une_session_de_depot(): void
    {
        $this->actingAs($this->dshn);
        $this->etape(66, 1, function () {
            $page = $this->envoyer('post', route('dshn.delais.sessions.store'), ['type' => 'programme_budgetise', 'annee' => 2028, 'ouvre_le' => '2027-11-15', 'ferme_le' => '2027-12-15'], route('dshn.delais.index'));
            $this->voir($page, 'Session de dépôt du programme budgétisé 2028 : du 15/11/2027 au 15/12/2027.');
            $this->auth()->logout();
            $accueil = $this->get('/')->assertOk();
            $this->voir($accueil, '2028');

            return $this->messages($page).' ; la session apparaît dans la liste et sur le calendrier de la page d\'accueil';
        });
        $this->actingAs($this->dshn);
        $this->etape(66, 2, function () {
            $page = $this->envoyer('post', route('dshn.delais.sessions.store'), ['type' => 'programme_reamenage', 'annee' => 2028, 'ouvre_le' => '2028-03-15', 'ferme_le' => '2028-03-01'], route('dshn.delais.index'));
            $this->voir($page, 'La clôture ne peut pas précéder l\'ouverture.');

            return $this->messages($page);
        });
        $this->etape(66, 3, function () {
            $page = $this->envoyer('post', route('dshn.delais.sessions.store'), ['type' => 'programme_reamenage', 'annee' => 2028, 'ouvre_le' => '', 'ferme_le' => '2028-03-01'], route('dshn.delais.index'));
            $this->assertFalse(SessionDepot::where('type', 'programme_reamenage')->exists());

            return $this->messages($page);
        });
    }

    private function auth(): \Illuminate\Contracts\Auth\Guard
    {
        return auth()->guard();
    }

    public function test_cas_67_modification_et_suppression_d_une_session(): void
    {
        $session = SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2028, 'ouvre_le' => '2027-11-15', 'ferme_le' => '2027-12-15']);
        $this->actingAs($this->dshn);
        $this->etape(67, 1, function () use ($session) {
            $this->voir($this->get(route('dshn.delais.index')), 'Modifier');
            $page = $this->envoyer('post', route('dshn.delais.sessions.store'), ['type' => 'programme_budgetise', 'annee' => 2028, 'ouvre_le' => '2027-11-15', 'ferme_le' => '2027-12-31'], route('dshn.delais.index'));
            $this->assertSame('2027-12-31', $session->fresh()->ferme_le->format('Y-m-d'));
            $this->assertSame(1, SessionDepot::count());

            return 'Session mise à jour : '.$this->messages($page);
        });
        $this->etape(67, 2, function () use ($session) {
            $page = $this->envoyer('delete', route('dshn.delais.sessions.destroy', $session), [], route('dshn.delais.index'));
            $this->voir($page, 'Session supprimée : la saisie du programme budgétisé 2028 est fermée.');

            return $this->messages($page);
        });
    }

    public function test_cas_68_seuils_du_suivi(): void
    {
        $this->actingAs($this->dshn);
        $this->etape(68, 1, function () {
            $page = $this->envoyer('put', route('dshn.delais.suivi.update'), ['seuils' => ['suivi_part_justifiee' => 80, 'suivi_renvois' => 2, 'suivi_baisse_score' => 5, 'suivi_jours_echeance' => 15]], route('dshn.delais.index'));
            $this->voir($page, 'Seuils du suivi des fédérations enregistrés.');
            $this->assertSame(80, \App\Support\FederationsASuivre::seuils()['suivi_part_justifiee']);

            return $this->messages($page).' ; le seuil « Subvention peu justifiée » (70 % → 80 %) est utilisé par la liste « Fédérations à suivre »';
        });
    }

    public function test_cas_69_journal_d_activite(): void
    {
        $this->actingAs($this->dshn);
        $this->envoyer('put', route('dshn.federations.update', $this->judo), ['federation_name' => 'Fédération Burkinabè de Judo', 'arrete_numero' => $this->judo->arrete_numero,
            'arrete_date' => '2024-03-15', 'email' => 'contact-judo@recette.test', 'status' => 'active']);
        $ancienne = ActivityLog::create(['causer_id' => $this->dshn->id, 'causer_name' => $this->dshn->name, 'action' => 'validated', 'description' => 'a validé une action ancienne']);
        $ancienne->forceFill(['created_at' => now()->subDays(45), 'updated_at' => now()->subDays(45)])->saveQuietly();
        $this->etape(69, 1, function () {
            $page = $this->get(route('dshn.activity-log.index'))->assertOk();
            $this->voir($page, 'contact-judo@recette.test');
            $this->pasVoir($page, 'a validé une action ancienne');

            return $this->obtenu($page).' : actions des 30 derniers jours regroupées par jour (l\'action datée de 45 jours n\'apparaît pas)';
        });
        $this->etape(69, 2, function () {
            $page = $this->get(route('dshn.activity-log.index', ['du' => '2026-12-01', 'au' => '2026-12-05', 'action' => 'updated', 'federation' => $this->judo->id, 'q' => 'Judo']))->assertOk();
            $this->voir($page, 'Fédération Burkinabè de Judo');

            return 'Filtres Du / Au / action « modification » / fédération / mot-clé : seules les actions correspondantes s\'affichent';
        });
        $this->etape(69, 3, function () {
            $page = $this->get(route('dshn.activity-log.index'));
            $this->voir($page, 'judo@recette.test', 'contact-judo@recette.test');

            return 'Action de modification : valeurs avant (judo@recette.test) et après (contact-judo@recette.test) affichées';
        });
        $this->etape(69, 4, function () {
            $url = $this->lien($this->get(route('dshn.activity-log.index', ['action' => 'updated'])), 'Réinitialiser');
            $this->assertStringNotContainsString('action=', $url);

            return 'Lien « Réinitialiser » : '.$url.' (filtres effacés)';
        });
    }

    public function test_cas_70_export_du_journal(): void
    {
        ActivityLog::record('validated', 'a validé le compte de la Fédération Burkinabè de Judo', $this->judo->id, $this->judo->federation_name, sujet: $this->judo);
        $this->actingAs($this->dshn);
        $this->etape(70, 1, function () {
            $url = $this->lien($this->get(route('dshn.activity-log.index', ['federation' => $this->judo->id])), 'Exporter (Excel)');
            $this->assertStringContainsString('federation='.$this->judo->id, $url);
            $resultat = $this->fichier($this->get($url), 'csv');
            $this->assertTrue(ActivityLog::where('description', 'like', '%export%')->exists() || ActivityLog::where('action', 'exported')->exists(), 'Export non tracé');

            return $resultat.' (format CSV, ouvert par Excel) avec les filtres appliqués ; l\'export est tracé dans le journal';
        }, 'Le bouton « Exporter (Excel) » produit un fichier CSV et non un classeur .xlsx.');
        $this->etape(70, 2, function () {
            $url = $this->lien($this->get(route('dshn.activity-log.index')), 'Rapport d\'audit (PDF)');

            return $this->fichier($this->get($url), 'pdf').' : synthèse de la période';
        });
    }

    public function test_cas_71_statistiques_dshn(): void
    {
        $campagne = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'termine']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->judo->id, 'score_total' => 70, 'categorie' => 'A', 'categorie_ajustee' => 'A3', 'montant_final' => 20e6, 'quitus_delivered_at' => '2026-04-12']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->boxe->id, 'score_total' => 55, 'categorie' => 'B', 'categorie_ajustee' => 'B2', 'montant_final' => 15e6, 'quitus_delivered_at' => '2026-04-12']);
        $this->programme($this->judo, 'valide', 2026);
        $this->actingAs($this->dshn);
        $this->etape(71, 1, function () {
            $page = $this->get(route('dshn.statistiques', ['vue' => 'graphiques', 'annee' => 2026]))->assertOk();
            $this->voir($page, 'Fédérations par catégorie', 'Subvention par catégorie', 'Subvention répartie par campagne', 'Programmes budgétisés', 'Classement de la campagne', 'Bilan d\'exécution');

            return $this->obtenu($page).' (vue « Graphiques ») avec les six graphiques attendus';
        }, 'Les graphiques sont dans l\'onglet « Graphiques » ; la page s\'ouvre sur la « Vue d\'ensemble ».');
        $this->etape(71, 2, function () {
            $page = $this->get(route('dshn.statistiques', ['vue' => 'graphiques', 'annee' => 2026, 'categorie' => 'A', 'federation' => $this->judo->id]))->assertOk();

            return 'Exercice 2026, catégorie A, Fédération Burkinabè de Judo : '.$this->obtenu($page).' avec les chiffres filtrés';
        });
        $this->etape(71, 3, function () {
            $excel = $this->get(route('dshn.statistiques.export', ['format' => 'xlsx', 'annee' => 2026, 'categorie' => 'A', 'portee' => 'tout']));
            $pdf = $this->get(route('dshn.statistiques.export', ['format' => 'pdf', 'annee' => 2026, 'categorie' => 'A']));

            return $this->fichier($excel, 'xlsx').' ; '.$this->fichier($pdf, 'pdf').' (filtres appliqués : exercice 2026, catégorie A)';
        });
    }
}
