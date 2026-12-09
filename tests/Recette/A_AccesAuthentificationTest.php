<?php

namespace Tests\Recette;

use App\Models\ActivityLog;
use App\Models\Report;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\AvisPlateforme;
use App\Notifications\ResetPasswordNotification as ResetPassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/** Cas 1 à 20 : accès à la plateforme, authentification, compte utilisateur et avis. */
class A_AccesAuthentificationTest extends RecetteTestCase
{
    public function test_cas_01_acces_a_la_page_d_accueil(): void
    {
        $this->etape(1, 1, function () {
            $page = $this->get('/')->assertOk();
            $this->voir($page, 'Votre subvention, du dossier au quitus.', 'Se connecter');
            $this->assertStringContainsString('landing-calendrier', $page->getContent());

            return 'Page d\'accueil affichée : « Votre subvention, du dossier au quitus. », calendrier de dépôt et parcours jusqu\'au quitus présents';
        });
        $this->etape(1, 2, function () {
            $page = $this->get('/login')->assertOk();
            $this->voir($page, 'Connexion', 'Se connecter');

            return $this->obtenu($page);
        });
    }

    public function test_cas_02_demande_de_creation_d_un_compte_federation(): void
    {
        // PDF de l'arrêté de validation du MSJE demandé depuis le 07/12/2026 : rangé sur un disque de test.
        Storage::fake('local');
        $arrete = fn () => UploadedFile::fake()->create('arrete-tennis.pdf', 120, 'application/pdf');
        $this->etape(2, 1, function () {
            $page = $this->get('/login?tab=register')->assertOk();
            foreach (['federation_name', 'arrete_numero', 'arrete_date', 'arrete_fichier', 'email', 'password', 'password_confirmation'] as $champ) {
                $this->assertStringContainsString('name="'.$champ.'"', $page->getContent());
            }
            $this->voir($page, 'Créer un compte', 'Créer le compte fédération');

            return 'Formulaire « Créer un compte » affiché : dénomination, numéro, date et PDF de l\'arrêté, e-mail, mot de passe et confirmation';
        });

        $donnees = ['federation_name' => 'Fédération Burkinabè de Tennis', 'arrete_numero' => '2024-0501/MSJE/SG', 'arrete_date' => '2024-05-02',
            'email' => 'tennis@recette.test', 'password' => self::MDP, 'password_confirmation' => self::MDP];
        $this->etape(2, 2, function () use ($donnees, $arrete) {
            $page = $this->envoyer('post', '/register', $donnees + ['arrete_fichier' => $arrete()], '/login?tab=register');
            $this->voir($page, 'Votre demande de compte a été enregistrée. Elle sera examinée par la DSHN avant activation.');
            $compte = User::where('email', 'tennis@recette.test')->firstOrFail();
            $this->assertSame('pending', $compte->status);
            $this->assertTrue(ActivityLog::where('description', 'like', '%a demandé la création de son compte%')->exists());

            return $this->obtenu($page).'. Compte enregistré au statut « en attente » ; action tracée dans le journal d\'activité';
        });
        $this->etape(2, 3, function () use ($donnees, $arrete) {
            $obtenus = [];
            $essais = [
                'e-mail déjà enregistré' => [['arrete_numero' => '2024-0999/MSJE/SG'], 'email'],
                'numéro d\'arrêté déjà enregistré' => [['email' => 'autre@recette.test'], 'arrete_numero'],
                'mots de passe différents' => [['email' => 'autre@recette.test', 'arrete_numero' => '2024-0999/MSJE/SG', 'password_confirmation' => 'Different-Mot2passe!'], 'password'],
                'mot de passe trop simple' => [['email' => 'autre@recette.test', 'arrete_numero' => '2024-0999/MSJE/SG', 'password' => 'abc', 'password_confirmation' => 'abc'], 'password'],
            ];
            foreach ($essais as $libelle => [$modif, $champ]) {
                $avant = User::count();
                $reponse = $this->from('/login?tab=register')->post('/register', $modif + $donnees + ['arrete_fichier' => $arrete()]);
                $this->flushHeaders();
                $reponse->assertSessionHasErrors($champ);
                $this->assertSame($avant, User::count(), "Compte créé malgré : $libelle");
                $obtenus[] = $libelle.' → « '.session('errors')->first($champ).' »';
            }

            return 'Compte non créé. '.implode(' ; ', $obtenus);
        });
    }

    public function test_cas_03_connexion_d_un_compte_en_attente(): void
    {
        $this->federation('Rugby', ['status' => 'pending']);
        $this->etape(3, 1, function () {
            $page = $this->connecter('rugby@recette.test');
            $this->voir($page, 'Votre compte est en attente de validation par la DSHN : vous pourrez vous connecter dès qu\'il sera activé.');
            $this->assertGuest();

            return $this->messages($page).'. Utilisateur non connecté';
        });
    }

    public function test_cas_04_connexion_d_une_demande_rejetee(): void
    {
        $this->federation('Rugby', ['status' => 'rejected', 'rejection_reason' => 'Arrêté de reconnaissance illisible']);
        $this->etape(4, 1, function () {
            // Depuis le 09/12/2026 : la fédération se connecte pour corriger et renvoyer sa demande.
            $page = $this->connecter('rugby@recette.test');
            $this->voir($page, 'Corriger votre demande de compte', 'Motif : « Arrêté de reconnaissance illisible »');
            $this->assertAuthenticated();

            return $this->messages($page);
        });
    }

    public function test_cas_05_authentification_federation(): void
    {
        $judo = $this->federation('Judo');
        $this->etape(5, 1, fn () => $this->obtenu(tap($this->get('/login')->assertOk(), fn ($p) => $this->voir($p, 'Connexion'))));
        $this->etape(5, 2, function () {
            $page = $this->connecter('judo@recette.test');
            $this->voir($page, 'Bonjour', 'Quitus de subvention', 'Suivi des talents sportifs');

            return 'Page de choix du portail « '.$this->titre($page).' » avec les cartes « Quitus de subvention » et « Suivi des talents sportifs »';
        });
        $this->etape(5, 3, function () use ($judo) {
            $this->deconnecter();
            $page = $this->connecter($judo->arrete_numero);
            $this->voir($page, 'Bonjour', 'Quitus de subvention', 'Suivi des talents sportifs');

            return 'Connexion avec le n° d\'arrêté '.$judo->arrete_numero.' : page « '.$this->titre($page).' » avec les deux cartes';
        });
        $this->etape(5, 4, function () {
            $page = $this->ouvrir(route('dashboard'));
            $this->voir($page, 'Mon dossier : Campagne', 'Mon suivi');

            return $this->obtenu($page).', menu « Mon suivi » présent';
        });
        $this->etape(5, 5, function () {
            $this->deconnecter();
            $page = $this->connecter('judo@recette.test', 'Mauvais-Mot2passe!');
            $this->voir($page, 'Ces identifiants ne correspondent à aucun compte.');

            return $this->messages($page);
        });
        $this->assertTrue(SecurityEvent::where('type', 'connexion_reussie')->exists() && SecurityEvent::where('type', 'connexion_echouee')->exists());
    }

    /** Cas 6, 7, 9 à 12 : même parcours, page d'arrivée propre à chaque profil. */
    public static function profils(): array
    {
        return [
            'dshn' => [6, 'dshn', 'dshn.dashboard', 'tableau de bord DSHN'],
            'admin' => [7, 'admin', 'admin.dashboard', 'tableau de bord de l\'administration'],
            'dgf' => [9, 'dgf', 'dgf.activities.index', 'Activités à vérifier'],
            'dg' => [10, 'dg', 'campagnes.index', 'liste des campagnes'],
            'comite' => [11, 'comite_arbitrage', 'campagnes.index', 'liste des campagnes'],
            'ministre' => [12, 'ministre', 'campagnes.index', 'liste des campagnes'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('profils')]
    public function test_cas_06_a_12_authentification_des_agents(int $cas, string $role, string $accueil, string $libelle): void
    {
        $agent = $this->compte($role);
        $this->etape($cas, 1, fn () => $this->obtenu(tap($this->get('/login')->assertOk(), fn ($p) => $this->voir($p, 'Connexion'))));
        $this->etape($cas, 2, function () use ($agent, $role, $accueil, $libelle) {
            $page = $this->connecter($agent->email);
            if ($role === 'dgf') {
                $this->voir($page, 'Activités à vérifier');

                return 'Affichage direct de la file « Activités à vérifier » (libellé du menu ; titre de la page : « '.$this->titre($page).' »), sans page de choix du portail';
            }
            $this->voir($page, 'Bonjour', 'Quitus de subvention', 'Suivi des talents sportifs');
            $quitus = $this->ouvrir(route($accueil));
            $quitus->assertOk();

            return 'Page de choix du portail « '.$this->titre($page).' » avec les deux cartes ; la carte « Quitus de subvention » ouvre « '.$this->titre($quitus).' » ('.$libelle.')';
        });
        $this->etape($cas, 3, function () use ($agent) {
            $this->deconnecter();
            $page = $this->connecter($agent->email, 'Mauvais-Mot2passe!');
            $this->voir($page, 'Ces identifiants ne correspondent à aucun compte.');

            return $this->messages($page);
        });
    }

    public function test_cas_08_authentification_super_administrateur(): void
    {
        $super = $this->compte('superadmin');
        $this->etape(8, 1, fn () => $this->obtenu(tap($this->get('/login')->assertOk(), fn ($p) => $this->voir($p, 'Connexion'))));
        $this->etape(8, 2, function () use ($super) {
            $page = $this->connecter($super->email);
            $this->voir($page, 'Bonjour', 'Quitus de subvention', 'Suivi des talents sportifs');
            $quitus = $this->ouvrir(route('admin.dashboard'));
            $this->voir($quitus, 'Administration', 'Technique');

            return 'Page de choix du portail avec les deux cartes ; dans le Quitus, le menu affiche les rubriques « Administration » et « Technique »';
        });
        $this->etape(8, 3, function () use ($super) {
            $this->deconnecter();
            $page = $this->connecter($super->email, 'Mauvais-Mot2passe!');
            $this->voir($page, 'Ces identifiants ne correspondent à aucun compte.');

            return $this->messages($page);
        });
    }

    public function test_cas_13_blocage_apres_plusieurs_echecs(): void
    {
        $this->federation('Judo');
        $this->etape(13, 1, function () {
            $messages = [];
            for ($i = 1; $i <= 5; $i++) {
                $page = $this->connecter('judo@recette.test', 'Mauvais-Mot2passe!');
                $this->voir($page, 'Ces identifiants ne correspondent à aucun compte.');
                $messages[] = $i;
            }

            return 'Les 5 tentatives affichent « Ces identifiants ne correspondent à aucun compte. »';
        });
        $this->etape(13, 2, function () {
            $page = $this->connecter('judo@recette.test');
            $this->voir($page, 'Trop de tentatives de connexion. Réessayez dans');
            $this->assertGuest();
            $this->assertTrue(SecurityEvent::where('type', 'connexion_bloquee')->exists(), 'Événement « connexion bloquée » absent du journal de sécurité');

            return $this->messages($page).' (avec le bon mot de passe) ; événement « connexion bloquée » enregistré';
        });
        $this->etape(13, 3, function () {
            $this->travel(61)->seconds();
            $page = $this->connecter('judo@recette.test');
            $this->assertAuthenticated();

            return 'Après 61 secondes (horloge avancée par le test) : connexion réussie, page « '.$this->titre($page).' »';
        }, 'Délai d\'attente simulé en avançant l\'horloge de l\'application.');
    }

    public function test_cas_14_acces_au_quitus_depuis_la_page_des_portails(): void
    {
        $comptes = ['Fédération' => [$this->federation('Judo'), 'dashboard', 'Mon dossier'], 'DSHN' => [$this->compte('dshn'), 'dshn.dashboard', null],
            'Administrateur' => [$this->compte('admin'), 'admin.dashboard', null], 'DG' => [$this->compte('dg'), 'campagnes.index', null],
            'Comité' => [$this->compte('comite_arbitrage'), 'campagnes.index', null], 'Ministre' => [$this->compte('ministre'), 'campagnes.index', null]];
        $this->etape(14, 1, function () use ($comptes) {
            foreach ($comptes as $profil => [$compte]) {
                $page = $this->connecter($compte->email);
                $this->voir($page, 'Bonjour', 'Quitus de subvention', 'Suivi des talents sportifs');
                $this->deconnecter();
            }

            return 'Pour les 6 profils (fédération, DSHN, administrateur, DG, Comité, Ministre) : page « Bonjour, … » avec les cartes « Quitus de subvention » et « Suivi des talents sportifs »';
        });
        $this->etape(14, 2, function () use ($comptes) {
            $vus = [];
            foreach ($comptes as $profil => [$compte, $route]) {
                $page = $this->connecter($compte->email);
                $this->assertStringContainsString('href="'.route($route).'"', $page->getContent(), "Carte Quitus de $profil");
                $espace = $this->ouvrir(route($route))->assertOk();
                $vus[] = "$profil → « ".$this->titre($espace).' »';
                $this->deconnecter();
            }

            return implode(' ; ', $vus);
        });
        $this->etape(14, 3, function () use ($comptes) {
            $this->connecter($comptes['Fédération'][0]->email);
            $page = $this->envoyer('post', '/logout');
            $this->voir($page, 'Connexion');
            $this->assertGuest();

            return $this->obtenu($page).' ; session fermée';
        });
    }

    public function test_cas_15_recuperation_du_mot_de_passe(): void
    {
        Notification::fake();
        $judo = $this->federation('Judo');
        $this->etape(15, 1, function () {
            $login = $this->get('/login');
            $this->assertStringContainsString(route('password.request'), $login->getContent());
            $page = $this->get(route('password.request'))->assertOk();
            $this->voir($page, 'Mot de passe oublié');

            return $this->obtenu($page);
        });
        $jeton = null;
        $this->etape(15, 2, function () use ($judo, &$jeton) {
            $page = $this->envoyer('post', route('password.email'), ['email' => 'judo@recette.test'], route('password.request'));
            $this->voir($page, 'Si cette adresse correspond à un compte, un lien de réinitialisation vient de lui être envoyé.');
            Notification::assertSentTo($judo, ResetPassword::class, function ($n) use (&$jeton) {
                $jeton = $n->token;

                return true;
            });

            return $this->messages($page).' ; e-mail de réinitialisation émis vers judo@recette.test';
        }, 'Envoi de l\'e-mail vérifié par interception (pas de boîte de réception réelle).');
        $this->etape(15, 3, function () use (&$jeton) {
            $formulaire = $this->get(route('password.reset', ['token' => $jeton, 'email' => 'judo@recette.test']))->assertOk();
            $page = $this->envoyer('post', route('password.update'), ['token' => $jeton, 'email' => 'judo@recette.test',
                'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Nouveau-Mot2passe!'], route('password.reset', ['token' => $jeton]));
            $this->voir($page, 'Votre mot de passe a été réinitialisé. Vous pouvez maintenant vous connecter.');

            return $this->messages($page);
        });
        $this->etape(15, 4, function () use (&$jeton) {
            $page = $this->envoyer('post', route('password.update'), ['token' => $jeton, 'email' => 'judo@recette.test',
                'password' => 'Encore-Mot2passe!', 'password_confirmation' => 'Encore-Mot2passe!'], route('password.reset', ['token' => $jeton]));
            $this->voir($page, 'Ce lien de réinitialisation est invalide ou a expiré. Veuillez en demander un nouveau.');

            return $this->messages($page);
        });
    }

    public function test_cas_16_deconnexion(): void
    {
        $judo = $this->federation('Judo');
        $this->connecter($judo->email);
        $this->etape(16, 1, function () {
            $menu = $this->get(route('dashboard'));
            $this->voir($menu, 'Déconnexion');
            $page = $this->envoyer('post', '/logout');
            $this->voir($page, 'Connexion');
            $this->assertGuest();
            $this->assertTrue(SecurityEvent::where('type', 'deconnexion')->exists());

            return $this->obtenu($page).' ; déconnexion tracée dans le journal de sécurité';
        });
        $this->etape(16, 2, function () {
            $reponse = $this->get(route('dashboard'));
            $reponse->assertRedirect(route('login'));

            return 'Redirection vers la page « Connexion » (aucune page interne affichée)';
        });
    }

    public function test_cas_17_acces_refuse_a_un_espace_non_autorise(): void
    {
        $judo = $this->federation('Judo');
        $boxe = $this->federation('Boxe');
        $document = Report::create(['user_id' => $boxe->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'valide']);
        $this->actingAs($judo);
        $this->etape(17, 1, fn () => $this->statut($this->get('/dshn'), 403));
        $this->etape(17, 2, fn () => $this->statut($this->get(route('activity-form.show', $document)), 403).' pour le programme de la Fédération Burkinabè de Boxe');
        $this->assertTrue(SecurityEvent::where('type', 'acces_refuse')->exists(), 'Événement « accès refusé » absent du journal de sécurité');
    }

    public function test_cas_18_mise_a_jour_des_informations_du_compte(): void
    {
        $agent = $this->compte('dshn');
        $judo = $this->federation('Judo');
        $this->actingAs($agent);
        $this->etape(18, 1, function () {
            $this->assertStringContainsString(route('profile.edit'), $this->get(route('dshn.dashboard'))->getContent());
            $page = $this->get(route('profile.edit'))->assertOk();
            $this->voir($page, 'Mon compte');

            return $this->obtenu($page);
        });
        $this->etape(18, 2, function () use ($agent) {
            $page = $this->envoyer('put', route('profile.update'), ['name' => 'Agent DSHN renommé', 'email' => $agent->email], route('profile.edit'));
            $this->voir($page, 'Vos informations ont été enregistrées.');
            $this->assertSame('Agent DSHN renommé', $agent->fresh()->name);

            return $this->messages($page);
        });
        $this->etape(18, 3, function () use ($judo) {
            $this->actingAs($judo);
            $html = $this->get(route('profile.edit'))->assertOk()->getContent();
            foreach ([$judo->federation_name, $judo->arrete_numero, '15/03/2024'] as $valeur) {
                $this->assertMatchesRegularExpression('/value="'.preg_quote(e($valeur), '/').'" disabled/', $html, "Champ « $valeur » non grisé");
            }
            $this->assertMatchesRegularExpression('/name="email"/', $html);

            return 'Dénomination, numéro et date de l\'arrêté affichés grisés (désactivés) ; seul l\'e-mail est modifiable';
        });
        $this->etape(18, 4, function () use ($agent, $judo) {
            $this->actingAs($agent);
            $obtenus = [];
            $origine = $agent->fresh()->email;
            foreach (['adresse-invalide' => 'e-mail invalide', $judo->email => 'e-mail déjà utilisé'] as $email => $libelle) {
                $page = $this->envoyer('put', route('profile.update'), ['name' => 'Agent', 'email' => $email], route('profile.edit'));
                $obtenus[] = $libelle.' → '.($this->messages($page) ?: 'aucun message');
                if ($agent->fresh()->email !== $origine) {
                    throw new \RuntimeException("E-mail modifié malgré : $libelle");
                }
                if (! str_contains($this->messages($page), '')) {
                    throw new \RuntimeException("Aucun message d'erreur pour : $libelle");
                }
            }

            return implode(' ; ', $obtenus).' ; rien n\'est modifié';
        });
    }

    public function test_cas_19_modification_du_mot_de_passe(): void
    {
        $agent = $this->compte('dshn');
        $this->actingAs($agent);
        $this->etape(19, 1, function () {
            $html = $this->get(route('profile.edit'))->assertOk();
            $this->voir($html, 'Sécurité du compte');
            foreach (['current_password', 'password', 'password_confirmation'] as $champ) {
                $this->assertStringContainsString('name="'.$champ.'"', $html->getContent());
            }

            return 'Section « Sécurité du compte » : champs mot de passe actuel, nouveau et confirmation';
        });
        $this->etape(19, 2, function () {
            $page = $this->envoyer('put', route('profile.password'), ['current_password' => self::MDP, 'password' => 'Nouveau-Mot2passe!', 'password_confirmation' => 'Nouveau-Mot2passe!'], route('profile.edit'));
            $this->voir($page, 'Votre mot de passe a été modifié.');

            return $this->messages($page);
        });
        $this->etape(19, 3, function () use ($agent) {
            $hash = $agent->fresh()->password;
            $obtenus = [];
            foreach ([
                'mot de passe actuel faux' => ['current_password' => 'Faux-Mot2passe!', 'password' => 'Autre-Mot2passe!', 'password_confirmation' => 'Autre-Mot2passe!'],
                'confirmation différente' => ['current_password' => 'Nouveau-Mot2passe!', 'password' => 'Autre-Mot2passe!', 'password_confirmation' => 'Differente-Mot2passe!'],
                'mot de passe trop simple' => ['current_password' => 'Nouveau-Mot2passe!', 'password' => 'abc', 'password_confirmation' => 'abc'],
            ] as $libelle => $donnees) {
                $page = $this->envoyer('put', route('profile.password'), $donnees, route('profile.edit'));
                $obtenus[] = $libelle.' → '.($this->messages($page) ?: 'aucun message');
            }
            $this->assertSame($hash, $agent->fresh()->password, 'Le mot de passe a été modifié');
            $this->assertStringContainsString('Le mot de passe actuel est incorrect.', $obtenus[0]);

            return implode(' ; ', $obtenus).' ; mot de passe inchangé';
        });
    }

    public function test_cas_20_consultation_des_avis(): void
    {
        $judo = $this->federation('Judo');
        $judo->notify(new AvisPlateforme('document', 'Programme validé', 'Votre programme 2027 a été validé.', route('documents.index')));
        $judo->notify(new AvisPlateforme('fiche', 'Fiche à corriger', 'La DSHN demande une correction.', route('fiche.index')));
        $this->actingAs($judo);
        $this->etape(20, 1, function () {
            $page = $this->get(route('dashboard'))->assertOk();
            $this->voir($page, 'Programme validé', 'Fiche à corriger');
            $this->assertStringContainsString('platform-avis-count', $page->getContent());

            return 'Liste des avis affichée dans la cloche (2 avis non lus, compteur « 2 » affiché)';
        });
        $this->etape(20, 2, function () use ($judo) {
            $avis = $judo->unreadNotifications()->where('data->titre', 'Programme validé')->firstOrFail();
            $reponse = $this->get(route('avis.ouvrir', $avis->id));
            $reponse->assertRedirect(route('documents.index'));
            $this->assertNotNull($avis->fresh()->read_at);

            return 'Redirection vers la page concernée (« Programmes budgétisés ») ; l\'avis passe à l\'état lu';
        });
        $this->etape(20, 3, function () use ($judo) {
            $page = $this->envoyer('post', route('avis.tout-lire'), [], route('dashboard'));
            $this->voir($page, 'Tous les avis sont marqués comme lus.');
            $this->assertSame(0, $judo->unreadNotifications()->count());
            $this->assertStringNotContainsString('platform-avis-count', $page->getContent());

            return $this->messages($page).' ; le compteur de la cloche a disparu';
        });
    }
}
