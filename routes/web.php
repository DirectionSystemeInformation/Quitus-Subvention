<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ActivityFormController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Dgf\ActivityController as DgfActivityController;
use App\Http\Controllers\Dshn\ActivityLogController;
use App\Http\Controllers\Dshn\CampaignController;
use App\Http\Controllers\Dshn\CanevasController;
use App\Http\Controllers\Dshn\DashboardController as DshnDashboardController;
use App\Http\Controllers\Dshn\DelaisController;
use App\Http\Controllers\Dshn\FicheRenseignementController as DshnFicheController;
use App\Http\Controllers\FicheRenseignementController;
use App\Http\Controllers\StatistiquesController;
use App\Http\Controllers\Dgf\FederationController as DgfFederationController;
use App\Http\Controllers\Dshn\FederationController;
use App\Http\Controllers\Dshn\PonderationController;
use App\Http\Controllers\Dshn\OuvertureSaisieController;
use App\Http\Controllers\Dshn\ReportController as DshnReportController;
use App\Http\Controllers\Dshn\SearchController as DshnSearchController;
use App\Http\Controllers\Dshn\UserController as DshnUserController;
use App\Http\Controllers\PortailController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Auth as AuthFacade;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (AuthFacade::check()) {
        return redirect()->route(portail_accueil(AuthFacade::user()));
    }

    // Calendrier de dépôt : l'accueil reste disponible même si la base ne répond pas.
    return view('landing', ['calendrier' => rescue(fn () => \App\Support\CalendrierDepot::accueil(), [])]);
})->name('home');

// Consignes aux moteurs de recherche (resources/robots.txt), servies par l'application pour porter
// un en-tête de cache explicite : fichier public, conservé une journée.
Route::get('/robots.txt', fn () => response(file_get_contents(resource_path('robots.txt')), 200, [
    'Content-Type' => 'text/plain; charset=UTF-8',
    'Cache-Control' => 'public, max-age=86400',
]))->withoutMiddleware('web')->name('robots');

// Choix du portail après connexion : Quitus (subventions) ou Suivi des talents.
Route::get('/portails', PortailController::class)->middleware('auth')->name('portails');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:formulaires-publics')->name('register');

    Route::get('/mot-de-passe-oublie', [PasswordResetController::class, 'showRequestForm'])->name('password.request');
    Route::post('/mot-de-passe-oublie', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:formulaires-publics')->name('password.email');
    Route::get('/reinitialiser-mot-de-passe/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reinitialiser-mot-de-passe', [PasswordResetController::class, 'reset'])->middleware('throttle:formulaires-publics')->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Demande de compte rejetée : la fédération la corrige et la renvoie (seul écran ouvert, voir EnsureCompteActif).
Route::middleware('auth')->prefix('demande-de-compte')->name('demande-compte.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Auth\DemandeCompteController::class, 'edit'])->name('edit');
    Route::put('/', [\App\Http\Controllers\Auth\DemandeCompteController::class, 'update'])->middleware('throttle:formulaires-publics')->name('update');
    Route::get('/arrete', [\App\Http\Controllers\Auth\DemandeCompteController::class, 'arrete'])->name('arrete');
});

Route::middleware(['auth', 'role:federation'])->group(function () {
    Route::get('/tableau-de-bord', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::get('/documents', [ActivityFormController::class, 'index'])->name('documents.index');

    Route::get('/programme-budgetise/remplir', [ActivityFormController::class, 'create'])
        ->defaults('type', 'programme_budgetise')
        ->name('programme-budgetise.create');
    Route::post('/programme-budgetise', [ActivityFormController::class, 'store'])
        ->defaults('type', 'programme_budgetise')
        ->name('programme-budgetise.store');

    Route::get('/programme-reamenage/remplir', [ActivityFormController::class, 'create'])
        ->defaults('type', 'programme_reamenage')
        ->name('programme-reamenage.create');
    Route::post('/programme-reamenage', [ActivityFormController::class, 'store'])
        ->defaults('type', 'programme_reamenage')
        ->name('programme-reamenage.store');

    // Gestion des activités réalisées : chaque activité, une fois validée par la DGF,
    // se déverse automatiquement en ligne budgétaire dans le rapport d'activité de
    // l'année concernée (voir Dgf\ActivityController::validate_()). Le rapport
    // d'activité n'est donc plus rempli manuellement (routes rapport-activite.* retirées).
    // Fiche de renseignement : évaluation annuelle d'exécution du programme d'activités.
    Route::get('/fiche-renseignement', [FicheRenseignementController::class, 'index'])->name('fiche.index');
    Route::put('/fiche-renseignement/{annee}', [FicheRenseignementController::class, 'save'])->whereNumber('annee')->name('fiche.save');
    Route::get('/fiche-renseignement/{annee}/pdf', [FicheRenseignementController::class, 'pdf'])->whereNumber('annee')->name('fiche.pdf');

    // Statistiques de la fédération (ses seules données) et leur export.
    Route::get('/mes-statistiques', [StatistiquesController::class, 'federation'])->name('statistiques.federation');
    Route::get('/mes-statistiques/export', [StatistiquesController::class, 'federation'])->middleware('journal.export:ses statistiques')->name('statistiques.federation.export');

    Route::get('/activites', [ActivityController::class, 'index'])->name('activities.index');
    Route::get('/activites/nouvelle', [ActivityController::class, 'create'])->name('activities.create');
    Route::post('/activites', [ActivityController::class, 'store'])->name('activities.store');
    Route::get('/activites/{activity}', [ActivityController::class, 'show'])->name('activities.show');
    Route::get('/activites/{activity}/modifier', [ActivityController::class, 'edit'])->name('activities.edit');
    Route::put('/activites/{activity}', [ActivityController::class, 'update'])->name('activities.update');
    Route::post('/activites/{activity}/soumettre', [ActivityController::class, 'submit'])->name('activities.submit');
    Route::post('/activites/{activity}/pieces', [ActivityController::class, 'addDocument'])->name('activities.documents.store');
    Route::delete('/activites/{activity}', [ActivityController::class, 'destroy'])->name('activities.destroy');
    Route::get('/activites/{activity}/pieces/{document}', [ActivityController::class, 'downloadDocument'])->name('activities.documents.download');
    Route::get('/activites/{activity}/pieces/{document}/voir', [ActivityController::class, 'viewDocument'])->name('activities.documents.view');
});

Route::get('/mes-documents/{report}', [ActivityFormController::class, 'show'])
    ->middleware('auth')
    ->name('activity-form.show');

Route::get('/mes-documents/{report}/pdf', [ActivityFormController::class, 'downloadPdf'])
    ->middleware('auth')
    ->name('activity-form.pdf');

Route::middleware('auth')->group(function () {
    // Re-confirmation du mot de passe avant une action sensible.
    Route::get('/confirmer-mot-de-passe', [\App\Http\Controllers\Auth\ConfirmationController::class, 'show'])->name('mot-de-passe.confirmer');
    Route::post('/confirmer-mot-de-passe', [\App\Http\Controllers\Auth\ConfirmationController::class, 'store'])->middleware('throttle:formulaires-publics');

    Route::get('/mon-profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/mon-profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/mon-profil/mot-de-passe', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Avis de la plateforme (cloche de l'en-tête), pour tous les rôles.
    Route::get('/avis', [\App\Http\Controllers\AvisController::class, 'index'])->name('avis.index');
    Route::post('/avis/tout-lire', [\App\Http\Controllers\AvisController::class, 'toutLire'])->name('avis.tout-lire');
    Route::get('/avis/{id}', [\App\Http\Controllers\AvisController::class, 'ouvrir'])->whereUuid('id')->name('avis.ouvrir');
});

// Routes de "back-office" partagées par les rôles DSHN et Admin : mêmes contrôleurs,
// mêmes vues, mais chaque rôle dispose de son propre préfixe et de ses propres noms de
// route (/dshn/... => dshn.*, /admin/... => admin.*). Voir app/helpers.php::role_route().
$backOfficeRoutes = function () {
    Route::get('/', [DshnDashboardController::class, 'index'])->name('dashboard');
    Route::get('/federations-a-suivre/export', [DshnDashboardController::class, 'exportSuivi'])->middleware('journal.export:fédérations à suivre')->name('federations-a-suivre.export');

    Route::get('/federations', [FederationController::class, 'index'])->name('federations.index');
    Route::get('/federations/{federation}', [FederationController::class, 'show'])->name('federations.show');
    Route::get('/federations/{federation}/arrete', [FederationController::class, 'arrete'])->name('federations.arrete');
    Route::post('/federations/{federation}/valider', [FederationController::class, 'validate_'])->name('federations.validate');
    Route::post('/federations/valider-plusieurs', [FederationController::class, 'bulkValidate'])->name('federations.bulk-validate');
    Route::post('/federations/{federation}/rejeter', [FederationController::class, 'reject'])->name('federations.reject');
    Route::put('/federations/{federation}', [FederationController::class, 'update'])->name('federations.update');
    Route::delete('/federations/{federation}', [FederationController::class, 'destroy'])->middleware('mot-de-passe.confirme')->name('federations.destroy');

    Route::get('/rapports', [DshnReportController::class, 'index'])->defaults('section', 'rapports')->name('reports.index');
    Route::get('/programmes', [DshnReportController::class, 'index'])->defaults('section', 'programmes')->name('programmes.index');
    Route::get('/rapports/{report}/telecharger', [DshnReportController::class, 'download'])->name('reports.download');
    Route::post('/rapports/{report}/valider', [DshnReportController::class, 'validate_'])->name('reports.validate');
    Route::post('/rapports/{report}/rejeter', [DshnReportController::class, 'reject'])->name('reports.reject');

    Route::get('/recherche', [DshnSearchController::class, 'index'])->name('search.index');

    Route::get('/canevas', [CanevasController::class, 'index'])->name('canevas.index');
    Route::post('/canevas/axes', [CanevasController::class, 'storeAxe'])->name('canevas.axes.store');
    Route::put('/canevas/axes/{axe}', [CanevasController::class, 'updateAxe'])->name('canevas.axes.update');
    Route::delete('/canevas/axes/{axe}', [CanevasController::class, 'destroyAxe'])->name('canevas.axes.destroy');
    Route::post('/canevas/axes/{axe}/sous-axes', [CanevasController::class, 'storeSousAxe'])->name('canevas.sous-axes.store');
    Route::put('/canevas/sous-axes/{sousAxe}', [CanevasController::class, 'updateSousAxe'])->name('canevas.sous-axes.update');
    Route::delete('/canevas/sous-axes/{sousAxe}', [CanevasController::class, 'destroySousAxe'])->name('canevas.sous-axes.destroy');

    Route::get('/ponderation', [PonderationController::class, 'index'])->name('ponderation.index');
    Route::put('/ponderation/grille', [PonderationController::class, 'updateGrille'])->name('ponderation.grille.update');
    Route::put('/ponderation/paliers', [PonderationController::class, 'updatePaliers'])->name('ponderation.paliers.update');
    Route::put('/ponderation/propositions', [PonderationController::class, 'updatePropositions'])->name('ponderation.propositions.update');

    // Fiches de renseignement des fédérations : vérification, modification, validation.
    Route::get('/fiches', [DshnFicheController::class, 'index'])->name('fiches.index');
    Route::get('/fiches/{fiche}', [DshnFicheController::class, 'show'])->name('fiches.show');
    Route::get('/fiches/{fiche}/pdf', [DshnFicheController::class, 'pdf'])->name('fiches.pdf');
    Route::put('/fiches/{fiche}', [DshnFicheController::class, 'update'])->name('fiches.update');
    Route::post('/fiches/{fiche}/valider', [DshnFicheController::class, 'valider'])->name('fiches.validate');
    Route::post('/fiches/{fiche}/corriger', [DshnFicheController::class, 'corriger'])->name('fiches.correct');

    // Journal d'activité : actions enregistrées, filtres et export CSV. DSHN et super administrateur ;
    // l'administrateur métier n'y a pas accès (volet Administration réservé au super administrateur).
    Route::get('/historique', [ActivityLogController::class, 'index'])->middleware('refuser.admin.metier')->name('activity-log.index');
    Route::get('/historique/rapport-audit', [ActivityLogController::class, 'rapport'])->middleware(['refuser.admin.metier', 'journal.export:rapport d’audit'])->name('activity-log.rapport');
    Route::get('/historique/export', [ActivityLogController::class, 'export'])->middleware(['refuser.admin.metier', 'journal.export:journal d’activité'])->name('activity-log.export');

    // Statistiques DSHN : campagne, répartition, documents, fiches de renseignement.
    Route::get('/statistiques', [StatistiquesController::class, 'dshn'])->name('statistiques');
    Route::get('/statistiques/export', [StatistiquesController::class, 'dshn'])->middleware('journal.export:statistiques DSHN')->name('statistiques.export');

    // Délais et sessions : délai de dépôt des justificatifs, sessions de dépôt des programmes budgétisés.
    Route::get('/delais', [DelaisController::class, 'index'])->name('delais.index');
    Route::put('/delais/justification', [DelaisController::class, 'updateJustification'])->name('delais.justification.update');
    Route::put('/delais/suivi', [DelaisController::class, 'updateSuivi'])->name('delais.suivi.update');
    Route::post('/delais/sessions', [DelaisController::class, 'storeSession'])->name('delais.sessions.store');
    Route::delete('/delais/sessions/{session}', [DelaisController::class, 'destroySession'])->name('delais.sessions.destroy');

    // Ouvertures exceptionnelles : la DSHN rouvre le dépôt des justifications après le délai
    // du quitus ; les programmes hors exercice restent réservés à l'administration (contrôleur).
    Route::post('/federations/{federation}/ouvertures', [OuvertureSaisieController::class, 'store'])->middleware('mot-de-passe.confirme')->name('ouvertures.store');
    Route::delete('/ouvertures/{ouverture}', [OuvertureSaisieController::class, 'destroy'])->middleware('mot-de-passe.confirme')->name('ouvertures.destroy');
};

Route::middleware(['auth', 'role:dshn'])->prefix('dshn')->name('dshn.')->group($backOfficeRoutes);

Route::middleware(['auth', 'role:admin', 'admin.ip'])->prefix('admin')->name('admin.')->group(function () use ($backOfficeRoutes) {
    $backOfficeRoutes();

    // Volet Administration (comptes, journal, statistiques de la plateforme) et actions techniques :
    // super administrateur uniquement. L'administrateur métier garde les écrans métier.
    Route::middleware('role:superadmin')->group(function () {
        Route::get('/statistiques-plateforme', [StatistiquesController::class, 'plateforme'])->name('plateforme');
        Route::get('/securite', [\App\Http\Controllers\Admin\JournalSecuriteController::class, 'index'])->name('securite.index');
        Route::get('/securite/export', [\App\Http\Controllers\Admin\JournalSecuriteController::class, 'export'])
            ->middleware('journal.export:journal de sécurité')->name('securite.export');
        Route::get('/sauvegardes', [\App\Http\Controllers\Admin\SauvegardeController::class, 'index'])->name('sauvegardes.index');
        Route::post('/sauvegardes', [\App\Http\Controllers\Admin\SauvegardeController::class, 'store'])->middleware('throttle:10,60')->name('sauvegardes.store');
        Route::get('/statistiques-plateforme/export', [StatistiquesController::class, 'plateforme'])->middleware('journal.export:statistiques de la plateforme')->name('plateforme.export');
        Route::put('/historique/conservation', [ActivityLogController::class, 'conservation'])->name('activity-log.conservation');
    });

    // Comptes et droits (super administrateur) : mot de passe re-confirmé depuis moins de 15 minutes.
    Route::middleware(['role:superadmin', 'mot-de-passe.confirme'])->group(function () {
        Route::get('/comptes', [DshnUserController::class, 'index'])->name('users.index');
        Route::post('/comptes', [DshnUserController::class, 'store'])->name('users.store');
        Route::put('/comptes/{user}', [DshnUserController::class, 'update'])->name('users.update');
        Route::delete('/comptes/{user}', [DshnUserController::class, 'destroy'])->name('users.destroy');
        // Accès de secours : le super administrateur débloque le compte d'un administrateur métier.
        Route::post('/comptes/{user}/secours', [DshnUserController::class, 'secours'])->name('users.secours');
    });

});

// Statistiques nationales (lecture seule) : DG, comité d'arbitrage, cabinet du ministre.
Route::middleware(['auth', 'role:dg,comite_arbitrage,ministre'])->prefix('statistiques-nationales')->name('statistiques.nationales')->group(function () {
    Route::get('/', [StatistiquesController::class, 'nationales']);
    Route::get('/export', [StatistiquesController::class, 'nationales'])->middleware('journal.export:statistiques nationales')->name('.export');
});

// Circuit de répartition budgétaire (étapes 3 à 12 du workflow officiel) - partagé
// entre DSHN/admin et les 3 acteurs du circuit d'arbitrage (DG, Comité, Ministre) ;
// chaque action vérifie en plus le rôle exact attendu dans le contrôleur.
Route::middleware(['auth', 'role:dshn,admin,dg,comite_arbitrage,ministre'])
    ->prefix('campagnes')->name('campagnes.')
    ->group(function () {
        Route::get('/', [CampaignController::class, 'index'])->name('index');
        Route::post('/', [CampaignController::class, 'store'])->name('store');
        Route::get('/{campaign}', [CampaignController::class, 'show'])->name('show');

        Route::post('/{campaign}/traitement', [CampaignController::class, 'advanceToPonderation'])->name('traitement');
        Route::get('/{campaign}/ponderation/{allocation}', [CampaignController::class, 'ponderationFederation'])->whereNumber('allocation')->name('ponderation.federation');
        Route::post('/{campaign}/ponderation', [CampaignController::class, 'updatePonderation'])->name('ponderation.update');
        Route::post('/{campaign}/ponderation/confirmer', [CampaignController::class, 'confirmPonderation'])->name('ponderation.confirm');
        Route::get('/{campaign}/evolution/{allocation}', [CampaignController::class, 'evolution'])->name('evolution');
        Route::get('/{campaign}/dossier/{allocation}', [CampaignController::class, 'dossierPdf'])->middleware('journal.export:dossier complet de la fédération')->name('dossier.pdf');
        Route::get('/{campaign}/bilan', [CampaignController::class, 'bilanPdf'])->middleware('journal.export:bilan de la campagne')->name('bilan.pdf');
        Route::get('/{campaign}/comparer', [CampaignController::class, 'comparer'])->name('comparer');
        Route::get('/{campaign}/comparer/pdf', [CampaignController::class, 'comparerPdf'])->middleware('journal.export:comparaison de fédérations')->name('comparer.pdf');
        Route::get('/{campaign}/ponderation/export', [CampaignController::class, 'exportPonderation'])->middleware('journal.export:pondération de la campagne')->name('ponderation.export');
        Route::get('/{campaign}/recapitulatif/export', [CampaignController::class, 'exportRecap'])->middleware('journal.export:récapitulatif de la campagne')->name('recap.export');
        Route::get('/{campaign}/classement/export', [CampaignController::class, 'exportClassement'])->middleware('journal.export:classement de la campagne')->name('classement.export');
        Route::get('/{campaign}/repartition-definitive/export', [CampaignController::class, 'exportRepartitionDefinitive'])->middleware('journal.export:répartition définitive de la campagne')->name('repartition-definitive.export');
        Route::post('/{campaign}/categorisation/confirmer', [CampaignController::class, 'advanceToRepartition'])->name('categorisation.confirm');
        Route::post('/{campaign}/repartition', [CampaignController::class, 'updateRepartition'])->name('repartition.update');
        Route::post('/{campaign}/soumettre-dg', [CampaignController::class, 'submitToDg'])->name('submit-dg');

        Route::post('/{campaign}/dg/valider', [CampaignController::class, 'dgValidate'])->name('dg.validate');
        Route::post('/{campaign}/dg/rejeter', [CampaignController::class, 'dgReject'])->name('dg.reject');

        Route::post('/{campaign}/arbitrage', [CampaignController::class, 'updateArbitrage'])->name('arbitrage.update');
        Route::post('/{campaign}/arbitrage/finaliser', [CampaignController::class, 'finalizeArbitrage'])->name('arbitrage.finalize');

        Route::post('/{campaign}/ministre/valider', [CampaignController::class, 'ministreValidate'])->name('ministre.validate');
        Route::post('/{campaign}/ministre/rejeter', [CampaignController::class, 'ministreReject'])->name('ministre.reject');

        Route::post('/{campaign}/session', [CampaignController::class, 'organizeSession'])->name('session.organize');

        Route::get('/{campaign}/federations/{federation}/quitus/preparer', [CampaignController::class, 'prepareQuitus'])->name('quitus.prepare');
        Route::post('/{campaign}/federations/{federation}/quitus/apercu', [CampaignController::class, 'previewQuitus'])->name('quitus.preview');
        Route::post('/{campaign}/federations/{federation}/quitus', [CampaignController::class, 'deliverQuitus'])->name('quitus.deliver');
    });

// Le téléchargement est aussi accessible à la fédération propriétaire ;
// le contrôleur vérifie l'appartenance et la délivrance effective du quitus.
Route::get('/campagnes/{campaign}/federations/{federation}/quitus', [CampaignController::class, 'downloadQuitus'])
    ->middleware('auth')
    ->name('campagnes.quitus.download');

// Vérification des activités réalisées par les fédérations, avant leur déversement
// dans le rapport d'activité (voir Dgf\ActivityController). L'admin y a aussi accès
// pour supervision, comme pour le reste du back-office.
Route::middleware(['auth', 'role:dgf,admin'])->prefix('dgf')->name('dgf.')->group(function () {
    Route::get('/activites', [DgfActivityController::class, 'index'])->name('activities.index');
    // Fédérations, programmes validés, quitus et justifications ; statistiques DGF.
    Route::get('/federations', [DgfFederationController::class, 'index'])->name('federations.index');
    Route::get('/federations/{federation}', [DgfFederationController::class, 'show'])->name('federations.show');
    Route::get('/statistiques', [StatistiquesController::class, 'dgf'])->name('statistiques');
    Route::get('/statistiques/export', [StatistiquesController::class, 'dgf'])->middleware('journal.export:statistiques DGF')->name('statistiques.export');
    Route::get('/activites/{activity}', [DgfActivityController::class, 'show'])->name('activities.show');
    Route::post('/activites/{activity}/valider', [DgfActivityController::class, 'validate_'])->name('activities.validate');
    Route::post('/activites/{activity}/rejeter', [DgfActivityController::class, 'reject'])->name('activities.reject');
    Route::get('/activites/{activity}/pieces/{document}', [DgfActivityController::class, 'downloadDocument'])->name('activities.documents.download');
    Route::get('/activites/{activity}/pieces/{document}/voir', [DgfActivityController::class, 'viewDocument'])->name('activities.documents.view');
});
