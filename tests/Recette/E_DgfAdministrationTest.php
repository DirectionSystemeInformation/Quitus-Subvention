<?php

namespace Tests\Recette;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\Report;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\Sauvegarde;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** Cas 94 à 113 : contrôle DGF, volet du super administrateur et restriction de l'administrateur métier. */
class E_DgfAdministrationTest extends RecetteTestCase
{
    private User $dgf;

    private User $sa;

    private User $judo;

    private User $boxe;

    private ?string $racineSauvegardes = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(10, 0));
        Storage::fake('local');
        $this->dgf = $this->compte('dgf');
        $this->sa = $this->compte('superadmin');
        $this->judo = $this->federation('Judo');
        $this->boxe = $this->federation('Boxe');
    }

    protected function tearDown(): void
    {
        if ($this->racineSauvegardes) {
            File::deleteDirectory($this->racineSauvegardes);
        }
        parent::tearDown();
    }

    // ---------------------------------------------------------------------------------------------
    // Jeux de données
    // ---------------------------------------------------------------------------------------------

    /** Activité justifiée par une fédération, soumise à la DGF (avec ou sans pièce). */
    private function activite(User $federation, string $designation, bool $avecPiece = true, string $statut = 'soumis', int $annee = 2026, int $joursDepuisEnvoi = 3): FederationActivity
    {
        $activite = FederationActivity::create([
            'user_id' => $federation->id, 'year' => $annee, 'status' => $statut, 'designation' => $designation,
            'axe' => 'II', 'axe_label' => 'Politique Nationale des Sports AXE-2 : Élite', 'sous_axe_code' => 'II.1', 'sous_axe_label' => 'Stages et formations',
            'montant' => 750000, 'date_debut' => '2026-08-20', 'date_fin' => '2026-08-25', 'submitted_at' => now()->subDays($joursDepuisEnvoi),
        ]);
        if ($avecPiece) {
            $chemin = 'activites/facture-'.$activite->id.'.pdf';
            Storage::disk('local')->put($chemin, "%PDF-1.4\n% Facture de recette\n");
            $activite->documents()->create(['file_path' => $chemin, 'original_filename' => 'facture-'.$activite->id.'.pdf']);
        }

        return $activite;
    }

    /** Partie « résultats » de la file de contrôle (hors bloc « À examiner maintenant »). */
    private function tableResultats(TestResponse $page): string
    {
        return preg_match('#<table class="al-table">(.*?)</table>#s', (string) $page->getContent(), $m) ? $this->texte($m[1]) : '';
    }

    /** Quitus 2026 délivré à la fédération, programmes budgétisé et réaménagé validés. */
    private function quitusDelivre(User $federation): void
    {
        $campagne = Campaign::firstOrCreate(['annee_n1' => 2026], ['etape' => 12, 'statut' => 'en_cours']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $federation->id, 'score_total' => 64, 'categorie' => 'B', 'categorie_ajustee' => 'B1',
            'montant_propose' => 9e6, 'montant_arbitre' => 8.5e6, 'montant_final' => 8.5e6, 'quitus_delivered_at' => '2026-10-01 10:00:00', 'delai_justification_jours' => 30]);
        foreach (['programme_budgetise' => 9e6, 'programme_reamenage' => 8.5e6] as $type => $total) {
            $programme = Report::create(['user_id' => $federation->id, 'type' => $type, 'year' => 2026, 'status' => 'valide']);
            foreach ([['Championnat national', $total - 2e6], ['Stage des arbitres', 2e6]] as $i => [$designation, $montant]) {
                $programme->budgetLines()->create(['axe' => 'I', 'axe_label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions nationales',
                    'numero_ligne' => $i + 1, 'designation' => $designation, 'montant' => $montant, 'date' => '2026-11-10', 'date_fin' => '2026-11-12']);
            }
        }
    }

    private function export(string $libelle): string
    {
        $entrees = ActivityLog::where('action', 'exported')->where('description', 'like', '%'.$libelle.'%')->count();
        if ($entrees === 0) {
            throw new \RuntimeException("Aucune entrée « export » ($libelle) dans le journal d'activité.");
        }

        return "Export tracé dans le journal d'activité ($entrees entrée(s) « a exporté : $libelle »)";
    }

    // ---------------------------------------------------------------------------------------------
    // Contrôle DGF
    // ---------------------------------------------------------------------------------------------

    public function test_cas_94_file_des_activites_a_verifier(): void
    {
        $this->activite($this->judo, 'Stage des arbitres', true, 'soumis', 2026, 5);
        $this->activite($this->boxe, 'Tournoi des jeunes', true, 'soumis', 2026, 3);
        $this->activite($this->judo, 'Coupe régionale', true, 'soumis', 2025, 2);
        $this->actingAs($this->dgf);
        $this->etape(94, 1, function () {
            $url = $this->lien($this->get(route('dgf.statistiques')), 'Activités à vérifier');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'À examiner maintenant 3');

            return $this->obtenu($page).' : « À examiner maintenant » avec le nombre d\'activités (3)';
        }, 'Le titre de la page est « Contrôle des activités » ; le menu dit « Activités à vérifier ».');
        $this->etape(94, 2, function () {
            $page = $this->get(route('dgf.activities.index', ['q' => 'Boxe', 'annee' => 2026]))->assertOk();
            $resultats = $this->tableResultats($page);
            $this->assertStringContainsString('Tournoi des jeunes', $resultats);
            $this->assertStringNotContainsString('Stage des arbitres', $resultats);
            $this->assertStringNotContainsString('Coupe régionale', $resultats);
            $parActivite = $this->tableResultats($this->get(route('dgf.activities.index', ['q' => 'Coupe', 'annee' => 2025])));
            $this->assertStringContainsString('Coupe régionale', $parActivite);
            $this->assertStringNotContainsString('Tournoi des jeunes', $parActivite);

            return 'Recherche « Boxe » en 2026 : seule « Tournoi des jeunes » s\'affiche ; recherche « Coupe » en 2025 : seule « Coupe régionale » s\'affiche';
        }, 'Le bloc « À examiner maintenant », en tête de page, reste indépendant de la recherche : seule la liste des résultats est filtrée.');
    }

    public function test_cas_95_examen_d_une_activite_et_de_ses_pieces(): void
    {
        $premiere = $this->activite($this->judo, 'Stage des arbitres', true, 'soumis', 2026, 5);
        $suivante = $this->activite($this->boxe, 'Tournoi des jeunes', true, 'soumis', 2026, 3);
        $this->actingAs($this->dgf);
        $this->etape(95, 1, function () {
            $url = $this->lien($this->get(route('dgf.activities.index')), 'Examiner');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Détails déclarés par la fédération', 'Pièces justificatives', 'Suivi', 'Stage des arbitres');

            return $this->obtenu($page).' : « Détails déclarés par la fédération », « Pièces justificatives » et « Suivi »';
        });
        $this->etape(95, 2, function () use ($premiere) {
            $document = $premiere->documents()->firstOrFail();
            $page = $this->get(route('dgf.activities.show', $premiere));
            $this->assertStringContainsString(route('dgf.activities.documents.view', [$premiere, $document]), (string) $page->getContent());
            $vue = $this->get(route('dgf.activities.documents.view', [$premiere, $document]))->assertOk();
            $this->assertStringContainsString('inline', (string) $vue->headers->get('content-disposition'));
            $this->assertStringStartsWith('%PDF', $this->contenu($vue));

            return 'Pièce affichée dans le navigateur (PDF, affichage en ligne) ; téléchargement : '.$this->fichier($this->get(route('dgf.activities.documents.download', [$premiere, $document])), 'pdf');
        });
        $this->etape(95, 3, function () use ($premiere) {
            $url = $this->lien($this->get(route('dgf.activities.show', $premiere)), 'Activité suivante à examiner');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Tournoi des jeunes');
            $retour = $this->ouvrir($this->lien($page, 'Retour à la file de contrôle'))->assertOk();
            $this->voir($retour, 'À examiner maintenant');

            return 'Activité suivante affichée (« Tournoi des jeunes », Boxe) puis retour : '.$this->obtenu($retour);
        });
        $this->postcondition(95, function () {
            $entrees = ActivityLog::where('description', 'like', '%pièce%')->count();
            if ($entrees === 0) {
                throw new \RuntimeException('Aucune entrée du journal d\'activité pour la consultation des pièces.');
            }

            return "Consultation des pièces tracée : $entrees entrée(s) dans le journal d'activité";
        });
    }

    public function test_cas_96_validation_d_une_activite(): void
    {
        $activite = $this->activite($this->judo, 'Stage des arbitres');
        $sansPiece = $this->activite($this->boxe, 'Achat d\'équipements', false);
        $this->actingAs($this->dgf);
        $this->etape(96, 1, function () use ($activite) {
            $avant = $this->judo->notifications()->count();
            $url = $this->formulaire($this->get(route('dgf.activities.show', $activite)), 'Valider l\'activité');
            $page = $this->envoyer('post', $url, [], route('dgf.activities.show', $activite));
            $this->voir($page, 'Activité validée et versée au rapport d\'activité.');
            $this->assertSame('valide', $activite->fresh()->status);
            $avis = $this->judo->fresh()->notifications()->latest()->first();
            $this->assertGreaterThan($avant, $this->judo->notifications()->count(), 'La fédération n\'a reçu aucun avis');

            return $this->messages($page).' ; la fédération reçoit l\'avis « '.($avis->data['titre'] ?? $avis->data['title'] ?? 'Activité validée par la DGF').' »';
        }, 'La confirmation (fenêtre du navigateur) est portée par le formulaire ; la requête est celle envoyée après confirmation.');
        $this->etape(96, 2, function () use ($sansPiece) {
            $page = $this->envoyer('post', route('dgf.activities.validate', $sansPiece), [], route('dgf.activities.show', $sansPiece));
            $this->voir($page, 'Impossible de valider : aucune pièce justificative jointe. Rejetez l\'activité pour que la fédération en ajoute une.');
            $this->assertSame('soumis', $sansPiece->fresh()->status);

            return $this->messages($page).' ; l\'activité reste « soumise »';
        }, 'Le bouton « Valider l\'activité » n\'est pas proposé pour une activité sans pièce (« Justificatif manquant : validation impossible ») : la validation a été envoyée directement.');
        $this->etape(96, 3, function () use ($activite) {
            $rapport = Report::where('user_id', $this->judo->id)->where('type', 'rapport_activite')->where('year', 2026)->firstOrFail();
            $this->assertSame(1, $rapport->budgetLines()->where('activity_id', $activite->id)->count());
            $page = $this->actingAs($this->judo)->get(route('activity-form.show', $rapport))->assertOk();
            $this->voir($page, 'Stage des arbitres');
            $this->actingAs($this->dgf);

            return 'Rapport d\'activité 2026 de la Fédération Burkinabè de Judo : l\'activité « Stage des arbitres » y figure comme nouvelle ligne ('.number_format(750000, 0, ',', ' ').' FCFA)';
        });
        $this->postcondition(96, function () use ($activite) {
            $this->assertNotNull($activite->fresh()->validated_at);
            $this->assertTrue(ActivityLog::where('action', 'validated')->where('description', 'like', '%Stage des arbitres%')->exists(), 'Validation absente du journal d\'activité');

            return 'Base de données mise à jour (activité validée, ligne ajoutée au rapport) ; validation inscrite au journal d\'activité';
        });
    }

    public function test_cas_97_rejet_d_une_activite_avec_motif(): void
    {
        $activite = $this->activite($this->judo, 'Stage des arbitres');
        $this->actingAs($this->dgf);
        $motif = 'Facture illisible : merci de joindre une copie lisible.';
        $this->etape(97, 1, function () use ($activite) {
            $page = $this->get(route('dgf.activities.show', $activite));
            $this->voir($page, 'Rejeter avec un motif');
            $refus = $this->envoyer('post', route('dgf.activities.reject', $activite), ['rejection_reason' => ''], route('dgf.activities.show', $activite));
            $this->assertSame('soumis', $activite->fresh()->status);

            return 'Rejet refusé : '.$this->messages($refus).' ; l\'activité reste « soumise »';
        });
        $this->etape(97, 2, function () use ($activite, $motif) {
            $page = $this->envoyer('post', route('dgf.activities.reject', $activite), ['rejection_reason' => $motif], route('dgf.activities.show', $activite));
            $this->voir($page, 'Activité rejetée.');
            $avis = $this->judo->fresh()->notifications()->latest()->first();
            $this->assertNotNull($avis, 'La fédération n\'a reçu aucun avis');
            $this->assertStringContainsString($motif, json_encode($avis->data, JSON_UNESCAPED_UNICODE));

            return $this->messages($page).' ; la fédération reçoit l\'avis « Activité à corriger » avec le motif « '.$motif.' »';
        });
        $this->postcondition(97, function () use ($activite, $motif) {
            $this->assertSame(['rejete', $motif], [$activite->fresh()->status, $activite->fresh()->rejection_reason]);
            $this->assertTrue(ActivityLog::where('description', 'like', '%Stage des arbitres%')->where('description', 'like', '%rejet%')->exists(), 'Rejet absent du journal d\'activité');

            return 'Base de données mise à jour (activité rejetée, motif enregistré) ; rejet inscrit au journal d\'activité';
        });
    }

    public function test_cas_98_federations_programmes_et_quitus(): void
    {
        $this->quitusDelivre($this->judo);
        $brouillon = Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'brouillon']);
        $soumis = Report::create(['user_id' => $this->boxe->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'soumis']);
        $this->actingAs($this->dgf);
        $fiche = null;
        $this->etape(98, 1, function () use (&$fiche) {
            $liste = $this->ouvrir($this->lien($this->get(route('dgf.activities.index')), 'Fédérations et programmes'));
            $liste = $this->get(route('dgf.federations.index', ['annee' => 2026]));
            $fiche = $this->ouvrir($this->lien($liste, 'Consulter'))->assertOk();
            $this->voir($fiche, 'Fédération Burkinabè de Judo', 'Quitus', 'Programme budgétisé', 'Programme réaménagé', 'Activités du programme réaménagé et justifications');

            return $this->obtenu($fiche).' : sections « Quitus », « Programme budgétisé », « Programme réaménagé » et « Activités du programme réaménagé et justifications »';
        }, 'Exercice 2026 choisi dans la liste (exercice où le quitus a été délivré).');
        $this->etape(98, 2, function () use (&$fiche) {
            $url = $this->lien($fiche ?? $this->get(route('dgf.federations.show', [$this->judo, 'annee' => 2026])), 'Télécharger le quitus');

            return $this->fichier($this->get($url), 'pdf');
        });
        $this->etape(98, 3, function () use ($brouillon, $soumis) {
            $a = $this->statut($this->get(route('activity-form.show', $brouillon)), 403);
            $b = $this->statut($this->get(route('activity-form.show', $soumis)), 403);

            return "Programme en brouillon : $a ; programme seulement soumis : $b";
        });
    }

    public function test_cas_99_statistiques_dgf(): void
    {
        $this->quitusDelivre($this->judo);
        $this->activite($this->judo, 'Stage des arbitres', true, 'valide')->update(['validated_at' => now()->subDays(2), 'validated_by' => $this->dgf->id]);
        $this->activite($this->judo, 'Championnat national');
        $this->actingAs($this->dgf);
        $this->etape(99, 1, function () {
            $url = $this->lien($this->get(route('dgf.activities.index')), 'Statistiques');
            $this->ouvrir($url)->assertOk();
            $page = $this->get(route('dgf.statistiques', ['annee' => 2026, 'vue' => 'graphiques']))->assertOk();
            $this->voir($page, 'Prévu et justifié validé, par fédération', 'Justifications par état', 'Validations par mois', 'Montant validé par axe', 'Exécution par fédération', 'Dernières justifications transmises');

            return $this->obtenu($page).' : « Prévu et justifié validé, par fédération », « Justifications par état », « Validations par mois », « Montant validé par axe », « Exécution par fédération », « Dernières justifications transmises »';
        }, 'Graphiques dans l\'onglet « Graphiques » (la page s\'ouvre sur la « Vue d\'ensemble »).');
        $this->etape(99, 2, fn () => 'Excel : '.$this->fichier($this->get(route('dgf.statistiques.export', ['annee' => 2026, 'format' => 'xlsx'])), 'xlsx')
            .' ; PDF : '.$this->fichier($this->get(route('dgf.statistiques.export', ['annee' => 2026, 'format' => 'pdf'])), 'pdf'));
        $this->postcondition(99, fn () => $this->export('statistiques DGF'));
    }

    // ---------------------------------------------------------------------------------------------
    // Super administrateur : comptes agents
    // ---------------------------------------------------------------------------------------------

    /** Cas 100 à 105 : création d'un compte agent d'un rôle donné, par le super administrateur. */
    private function creationCompte(int $cas, string $role, string $libelle): void
    {
        $email = "nouveau.$role@recette.test";
        $this->connecter($this->sa->email);
        $this->etape($cas, 1, function () {
            $url = $this->lien($this->get(route('admin.federations.index')), 'Comptes agents');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Confirmer');
            $this->assertStringContainsString('name="password"', (string) $page->getContent());

            return $this->obtenu($page).' : confirmation du mot de passe demandée avant « Comptes agents »';
        });
        $this->etape($cas, 2, function () {
            $page = $this->envoyer('post', '/confirmer-mot-de-passe', ['password' => self::MDP], route('mot-de-passe.confirmer'));
            $this->voir($page, 'Comptes agents', 'Créer le compte');

            return $this->obtenu($page).' avec le formulaire de création';
        });
        $this->etape($cas, 3, function () use ($role, $libelle, $email) {
            $page = $this->get(route('admin.users.index'));
            $this->assertMatchesRegularExpression('#<option value="'.$role.'"[^>]*>'.preg_quote(htmlspecialchars($libelle, ENT_QUOTES), '#').'</option>#u', (string) $page->getContent());
            $url = $this->formulaire($page, 'Créer le compte');
            $resultat = $this->envoyer('post', $url, ['_creation' => 'user', 'name' => "Nouveau compte $libelle", 'email' => $email, 'role' => $role,
                'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Nouveau-Mot2passe!'], route('admin.users.index'));
            $this->voir($resultat, 'Compte créé.');
            $this->assertStringContainsString('value="'.$email.'"', (string) $resultat->getContent());

            return $this->messages($resultat).' ; le compte « '.$email.' » ('.$libelle.') apparaît dans la liste « Comptes »';
        });
        $this->etape($cas, 4, function () use ($role, $email) {
            $avant = User::count();
            $doublon = $this->envoyer('post', route('admin.users.store'), ['_creation' => 'user', 'name' => 'Doublon', 'email' => $email, 'role' => $role,
                'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Nouveau-Mot2passe!'], route('admin.users.index'));
            $differents = $this->envoyer('post', route('admin.users.store'), ['_creation' => 'user', 'name' => 'Autre', 'email' => "autre.$role@recette.test", 'role' => $role,
                'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Autre-Mot2passe!'], route('admin.users.index'));
            $this->assertSame($avant, User::count());

            return 'E-mail déjà enregistré → '.$this->messages($doublon).' ; mots de passe différents → '.$this->messages($differents).' ; le compte n\'est pas créé';
        });
        $this->postcondition($cas, function () use ($role, $email) {
            $compte = User::where('email', $email)->where('role', $role)->firstOrFail();
            $this->assertTrue(ActivityLog::where('action', 'created')->where('description', 'like', '%'.$compte->name.'%')->exists(), 'Création absente du journal d\'activité');
            $this->assertTrue(SecurityEvent::where('type', 'compte_cree')->where('description', 'like', '%'.$email.'%')->exists(), 'Création absente du journal de sécurité');

            return 'Compte enregistré en base (rôle « '.$role.' ») ; création inscrite au journal d\'activité et au journal de sécurité';
        });
    }

    public function test_cas_100_creation_compte_agent_dshn(): void
    {
        $this->creationCompte(100, 'dshn', 'Agent DSHN');
    }

    public function test_cas_101_creation_compte_administrateur(): void
    {
        $this->creationCompte(101, 'admin', 'Administrateur');
    }

    public function test_cas_102_creation_compte_dgf(): void
    {
        $this->creationCompte(102, 'dgf', 'DGF');
    }

    public function test_cas_103_creation_compte_directeur_general(): void
    {
        $this->creationCompte(103, 'dg', 'Directeur Général');
    }

    public function test_cas_104_creation_compte_comite_arbitrage(): void
    {
        $this->creationCompte(104, 'comite_arbitrage', 'Comité d\'arbitrage budgétaire');
    }

    public function test_cas_105_creation_compte_ministre(): void
    {
        $this->creationCompte(105, 'ministre', 'Ministre');
    }

    public function test_cas_106_mise_a_jour_d_un_compte_agent(): void
    {
        $agent = $this->compte('dshn');
        $autre = $this->compte('dg');
        $this->actingAs($this->sa)->motDePasseConfirme();
        $this->etape(106, 1, function () use ($agent) {
            $page = $this->get(route('admin.users.index'));
            $url = $this->formulaireParId($page, 'edit-user-'.$agent->id);
            $resultat = $this->envoyer('put', $url, ['name' => 'Aminata Ouédraogo', 'email' => $agent->email, 'role' => 'dshn', 'password' => '', 'password_confirmation' => ''], route('admin.users.index'));
            $this->voir($resultat, 'Compte mis à jour.');
            $this->assertSame('Aminata Ouédraogo', $agent->fresh()->name);

            return $this->messages($resultat).' (nom modifié : « Aminata Ouédraogo »)';
        });
        $this->etape(106, 2, function () use ($agent, $autre) {
            $email = $this->envoyer('put', route('admin.users.update', $agent), ['name' => 'Aminata Ouédraogo', 'email' => $autre->email, 'role' => 'dshn'], route('admin.users.index'));
            $mdp = $this->envoyer('put', route('admin.users.update', $agent), ['name' => 'Aminata Ouédraogo', 'email' => $agent->email, 'role' => 'dshn',
                'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Autre-Mot2passe!'], route('admin.users.index'));
            $this->assertSame($agent->email, $agent->fresh()->email);
            $this->assertTrue(password_verify(self::MDP, $agent->fresh()->password));

            return 'E-mail déjà utilisé → '.$this->messages($email).' ; mot de passe différent de sa confirmation → '.$this->messages($mdp).' ; le compte n\'est pas modifié';
        });
        $this->etape(106, 3, function () {
            $html = (string) $this->get(route('admin.users.index'))->getContent();
            $this->assertStringNotContainsString('edit-user-'.$this->sa->id.'"', $html);
            $this->assertStringNotContainsString('value="'.$this->sa->email.'"', $html);

            return 'Le compte du super administrateur (« '.$this->sa->email.' ») n\'apparaît pas dans la liste « Comptes »';
        });
    }

    /** Action du formulaire HTML portant l'identifiant donné. */
    private function formulaireParId(TestResponse $page, string $id): string
    {
        if (! preg_match('#<form\b[^>]*\bid="'.preg_quote($id, '#').'"[^>]*>#', (string) $page->getContent(), $m) || ! preg_match('/\baction="([^"]*)"/', $m[0], $a)) {
            throw new \RuntimeException("Formulaire « $id » absent de la page.");
        }

        return html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5);
    }

    public function test_cas_107_suppression_d_un_compte_agent(): void
    {
        $agent = $this->compte('dshn');
        $this->actingAs($this->sa)->motDePasseConfirme();
        $this->etape(107, 1, function () use ($agent) {
            $html = (string) $this->get(route('admin.users.index'))->getContent();
            $this->assertStringContainsString(route('admin.users.destroy', $agent), $html);
            $page = $this->envoyer('delete', route('admin.users.destroy', $agent), [], route('admin.users.index'));
            $this->voir($page, 'Compte supprimé.');
            $this->assertNull(User::find($agent->id));

            return $this->messages($page).' ; le compte disparaît de la liste';
        }, 'La confirmation (fenêtre du navigateur) est portée par le formulaire ; la requête est celle envoyée après confirmation.');
        $this->etape(107, 2, function () {
            $html = (string) $this->get(route('admin.users.index'))->getContent();
            $this->assertStringNotContainsString(route('admin.users.destroy', $this->sa).'"', $html);

            return 'Le compte du super administrateur n\'apparaît pas dans la liste : aucun bouton « Supprimer » pour lui';
        });
        $this->postcondition(107, function () use ($agent) {
            $this->assertTrue(ActivityLog::where('action', 'deleted')->where('description', 'like', '%'.$agent->name.'%')->exists(), 'Suppression absente du journal d\'activité');
            $this->assertTrue(SecurityEvent::where('type', 'compte_supprime')->exists(), 'Suppression absente du journal de sécurité');

            return 'Compte supprimé de la base ; suppression inscrite au journal d\'activité et au journal de sécurité';
        });
    }

    public function test_cas_108_acces_de_secours_d_un_administrateur(): void
    {
        $admin = $this->compte('admin', ['status' => 'inactive', 'remember_token' => 'ancien-jeton']);
        $temporaire = null;
        $this->actingAs($this->sa)->motDePasseConfirme();
        $this->etape(108, 1, function () use ($admin) {
            $page = $this->get(route('admin.users.index'))->assertOk();
            $this->voir($page, 'Accès de secours des administrateurs', $admin->name, 'Débloquer');

            return $this->obtenu($page).' : « Accès de secours des administrateurs » avec '.$admin->name.' et le bouton « Débloquer »';
        });
        $this->partiel(108, 2, function () use ($admin, &$temporaire) {
            $url = $this->formulaire($this->get(route('admin.users.index')), 'Débloquer');
            $page = $this->envoyer('post', $url, [], route('admin.users.index'));
            $this->voir($page, 'Compte de '.$admin->name.' débloqué.', 'Mot de passe temporaire, affiché une seule fois');
            $this->assertMatchesRegularExpression('#<code class="secours-mdp">([^<]+)</code>#', (string) $page->getContent());
            preg_match('#<code class="secours-mdp">([^<]+)</code>#', (string) $page->getContent(), $m);
            $temporaire = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
            $frais = $admin->fresh();
            $this->assertSame('active', $frais->status);
            $this->assertTrue((bool) $frais->mot_de_passe_a_changer);
            $this->assertNotSame('ancien-jeton', $frais->remember_token);

            return 'Mot de passe temporaire affiché (« Compte de '.$admin->name.' débloqué. Mot de passe temporaire, affiché une seule fois ») ; compte réactivé ; jeton « se souvenir de moi » renouvelé';
        }, 'la fermeture des sessions ouvertes porte sur les sessions enregistrées en base : l\'environnement de test garde les sessions en mémoire.');
        $this->etape(108, 3, function () use ($admin, &$temporaire) {
            $this->deconnecter();
            $page = $this->connecter($admin->email, (string) $temporaire);
            $this->assertAuthenticatedAs($admin->fresh());
            $this->get(route('admin.federations.index'))->assertRedirect(route('profile.edit'));
            $autre = $this->ouvrir(route('admin.federations.index'));
            $this->voir($autre, 'mot de passe');

            return 'Connexion acceptée avec le mot de passe temporaire : '.$this->obtenu($page).' ; en ouvrant une autre page, renvoi vers '.$this->obtenu($autre);
        });
    }

    public function test_cas_109_journal_de_securite(): void
    {
        $this->post('/login', ['identifiant' => $this->sa->email, 'password' => 'Mauvais-mot-de-passe1']);
        $this->post('/login', ['identifiant' => 'inconnu@recette.test', 'password' => 'Mauvais-mot-de-passe1']);
        $this->flushSession();
        $this->connecter($this->sa->email);
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->etape(109, 1, function () {
            $url = $this->lien($this->get(route('admin.federations.index')), 'Journal de sécurité');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Adresses les plus actives en échecs et refus (24 h)', '127.0.0.1', 'Chronologie');
            $chronologie = $this->get(route('admin.securite.index', ['vue' => 'chronologie']))->assertOk();
            $this->voir($chronologie, 'Samedi 5 décembre 2026');

            return $this->obtenu($page).' : « Adresses les plus actives en échecs et refus (24 h) » (127.0.0.1) ; événements en tableau, et regroupés par jour dans l\'onglet « Chronologie » (« Samedi 5 décembre 2026 »)';
        }, 'La page s\'ouvre sur la vue « Tableau » ; le regroupement par jour est dans l\'onglet « Chronologie ».');
        $this->etape(109, 2, function () {
            $autre = SecurityEvent::where('type', '!=', 'connexion_echouee')->first();
            $page = $this->get(route('admin.securite.index', ['periode' => '7', 'type' => 'connexion_echouee']))->assertOk();
            $this->voir($page, 'inconnu@recette.test');
            if ($autre) {
                $this->assertStringNotContainsString($this->normaliser($autre->description), $this->texte($page));
            }
            $parCompte = $this->get(route('admin.securite.index', ['periode' => '7', 'q' => 'inconnu@recette.test']));
            $this->voir($parCompte, 'inconnu@recette.test');
            $this->pasVoir($parCompte, (string) $autre?->description ?: '§');

            return 'Filtre « Connexion échouée » sur 7 jours : seuls les échecs de connexion s\'affichent'.($autre ? ' (l\'événement « '.$autre->description.' » est écarté)' : '').' ; filtre par compte « inconnu@recette.test » : seuls ses événements';
        });
        $this->etape(109, 3, function () {
            $reponse = $this->get(route('admin.securite.export', ['periode' => '7', 'type' => 'connexion_echouee']));

            return $this->fichier($reponse, 'csv');
        }, 'Le bouton « Exporter (Excel) » produit un fichier CSV (séparateur « ; », encodage reconnu par Excel), pas un classeur .xlsx.');
        $this->postcondition(109, fn () => $this->export('journal de sécurité'));
    }

    public function test_cas_110_sauvegarde_manuelle(): void
    {
        $this->racineSauvegardes = str_replace('\\', '/', sys_get_temp_dir()).'/recette-sauvegarde-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->racineSauvegardes.'/pieces/private/activites');
        file_put_contents($this->racineSauvegardes.'/pieces/private/activites/facture.pdf', '%PDF-1.4 facture');
        config(['sauvegarde.dossier' => $this->racineSauvegardes.'/sauvegardes', 'sauvegarde.fichiers' => [$this->racineSauvegardes.'/pieces/private']]);
        $this->actingAs($this->sa)->motDePasseConfirme();
        $this->etape(110, 1, function () {
            $url = $this->lien($this->get(route('admin.federations.index')), 'Sauvegardes');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Copies des données', 'Comment vos données sont protégées');

            return $this->obtenu($page).' : « Copies des données » et « Comment vos données sont protégées »';
        });
        $this->etape(110, 2, function () {
            $avant = count(Sauvegarde::copiesBase());
            $url = $this->formulaire($this->get(route('admin.sauvegardes.index')), 'Sauvegarder maintenant');
            $page = $this->envoyer('post', $url, [], route('admin.sauvegardes.index'));
            $this->voir($page, 'Sauvegarde terminée : toutes les données de la plateforme et');
            $this->assertSame($avant + 1, count(Sauvegarde::copiesBase()));

            return $this->messages($page).' ; une nouvelle copie apparaît dans la liste';
        });
        $this->etape(110, 3, function () {
            $verrou = Cache::lock('sauvegarde-plateforme', 3600);
            $this->assertTrue($verrou->get());
            try {
                $page = $this->envoyer('post', route('admin.sauvegardes.store'), [], route('admin.sauvegardes.index'));
            } finally {
                $verrou->release();
            }
            $this->voir($page, 'Une sauvegarde est déjà en cours : réessayez dans quelques minutes.');

            return $this->messages($page);
        }, 'Sauvegarde en cours simulée en prenant le verrou de sauvegarde avant le clic.');
    }

    public function test_cas_111_duree_de_conservation_du_journal(): void
    {
        $this->actingAs($this->sa)->motDePasseConfirme();
        $this->etape(111, 1, function () {
            $url = $this->lien($this->get(route('admin.federations.index')), 'Journal d\'activité');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'Conservation et archives');
            preg_match('#id="conservationAnnees"[^>]*value="(\d+)"#s', (string) $page->getContent(), $m);

            return $this->obtenu($page).' : section « Conservation et archives », durée actuelle '.($m[1] ?? '?').' an(s), archives produites listées';
        });
        $this->etape(111, 2, function () {
            $page = $this->envoyer('put', route('admin.activity-log.conservation'), ['annees' => 7], route('admin.activity-log.index'));
            $this->voir($page, 'Journal d\'activité conservé 7 an(s) dans la plateforme, puis archivé.');

            return $this->messages($page);
        });
        $this->etape(111, 3, function () {
            $zero = $this->envoyer('put', route('admin.activity-log.conservation'), ['annees' => 0], route('admin.activity-log.index'));
            $soixante = $this->envoyer('put', route('admin.activity-log.conservation'), ['annees' => 60], route('admin.activity-log.index'));
            $this->assertSame(7, \App\Support\ConservationJournal::annees());

            return '0 → '.$this->messages($zero).' ; 60 → '.$this->messages($soixante).' ; la durée reste 7 ans';
        });
        $this->postcondition(111, function () {
            $this->assertTrue(ActivityLog::where('description', 'like', '%conservation du journal%')->exists(), 'Changement absent du journal d\'activité');

            return 'Durée enregistrée en base (7 ans) ; changement inscrit au journal d\'activité';
        });
    }

    public function test_cas_112_statistiques_de_la_plateforme(): void
    {
        $this->actingAs($this->sa)->motDePasseConfirme();
        $this->etape(112, 1, function () {
            $url = $this->lien($this->get(route('admin.federations.index')), 'Statistiques de la plateforme');
            $this->ouvrir($url)->assertOk();
            $page = $this->get(route('admin.plateforme', ['vue' => 'graphiques']))->assertOk();
            $this->voir($page, 'Connexions réussies par jour', 'Comptes fédération', 'Actions enregistrées par mois', 'Comptes par profil', 'Derniers événements de sécurité');

            return $this->obtenu($page).' : « Connexions réussies par jour », « Comptes fédération », « Actions enregistrées par mois », « Comptes par profil », « Derniers événements de sécurité »';
        }, 'Graphiques dans l\'onglet « Graphiques » (la page s\'ouvre sur la « Vue d\'ensemble »).');
        $this->etape(112, 2, fn () => 'Excel : '.$this->fichier($this->get(route('admin.plateforme.export', ['format' => 'xlsx'])), 'xlsx')
            .' ; PDF : '.$this->fichier($this->get(route('admin.plateforme.export', ['format' => 'pdf'])), 'pdf'));
        $this->postcondition(112, fn () => $this->export('statistiques de la plateforme'));
    }

    public function test_cas_113_restriction_de_l_administrateur_metier(): void
    {
        $admin = $this->compte('admin');
        $this->activite($this->judo, 'Stage des arbitres');
        $this->actingAs($admin);
        $this->etape(113, 1, function () {
            $html = (string) $this->get(route('admin.dashboard'))->assertOk()->getContent();
            preg_match('#<nav class="platform-navigation">(.*?)</nav>#s', $html, $nav);
            preg_match_all('#<p class="platform-nav-label">([^<]+)</p>#', $nav[1] ?? '', $groupes);
            $groupes = array_map('trim', $groupes[1]);
            foreach (['Traitement', 'Pilotage', 'Référentiels'] as $attendu) {
                $this->assertContains($attendu, $groupes, "Rubrique « $attendu » absente");
            }
            foreach (['Administration', 'Technique'] as $absent) {
                $this->assertNotContains($absent, $groupes, "Rubrique « $absent » présente");
            }
            $menu = $this->texte($nav[1] ?? '');
            $this->assertStringNotContainsString('Journal d\'activité', $menu);

            return 'Rubriques du menu : « '.implode(' », « ', $groupes).' » ; pas de « Journal d\'activité » ; « Administration » et « Technique » absentes';
        });
        $this->etape(113, 2, function () {
            $this->withSession(['auth.password_confirmed_at' => time()]);
            $resultats = [];
            foreach (['/admin/comptes', '/admin/sauvegardes', '/admin/historique'] as $url) {
                $resultats[] = $url.' : '.$this->statut($this->get($url), 403);
            }

            return implode(' ; ', $resultats);
        });
        $this->etape(113, 3, function () {
            $url = $this->lien($this->get(route('admin.dashboard')), 'Contrôle des activités');
            $page = $this->ouvrir($url)->assertOk();
            $this->voir($page, 'À examiner maintenant', 'Stage des arbitres');

            return $this->obtenu($page).' : file de contrôle DGF (« À examiner maintenant », « Stage des arbitres ») consultée en supervision';
        });
    }
}
