<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Talents\AccesTalents;
use App\Support\JournalSecurite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Hachage bcrypt d'un mot de passe aléatoire, comparé quand l'identifiant n'existe pas. */
    private const HACHAGE_FICTIF = '$2y$12$v/3OVPap7eL.WugAqvOoCOO52IcJ/k5YoQWjxokHqz/08UYz8bS8W';

    /**
     * Valeurs de ?tab= qui ouvrent l'onglet « Créer un compte ». « register » reste reconnu pour les anciens
     * liens ; les nouveaux utilisent « inscription », mot absent des attributs de la page (ZAP y verrait
     * une valeur recopiée, comme avec registerEmail).
     */
    private const ONGLET_INSCRIPTION = ['inscription', 'register'];

    public function showLogin(Request $request)
    {
        // Liste blanche : toute autre valeur de ?tab= est ignorée (onglet « Connexion »), jamais réutilisée telle quelle.
        $onglet = in_array($request->query('tab'), self::ONGLET_INSCRIPTION, true) ? 'register' : 'login';

        return view('auth.login', ['onglet' => $onglet]);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'identifiant' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        // Anti force brute : 5 essais par minute pour un même identifiant depuis une même adresse IP,
        // et 20 essais par minute depuis une même adresse IP, tous identifiants confondus.
        $cleCompte = 'connexion:'.Str::lower(trim($credentials['identifiant'])).'|'.$request->ip();
        $cleIp = 'connexion-ip:'.$request->ip();
        foreach ([[$cleCompte, 5], [$cleIp, 20]] as [$cle, $max]) {
            if (RateLimiter::tooManyAttempts($cle, $max)) {
                JournalSecurite::enregistrer('connexion_bloquee', 'avertissement', 'Connexion bloquée après trop d’essais pour « '.Str::limit($credentials['identifiant'], 80).' »', null, ['attente_secondes' => RateLimiter::availableIn($cle)], $credentials['identifiant']);
                throw ValidationException::withMessages([
                    'identifiant' => 'Trop de tentatives de connexion. Réessayez dans '.RateLimiter::availableIn($cle).' secondes.',
                ]);
            }
        }

        $user = User::where('email', $credentials['identifiant'])
            ->orWhere('arrete_numero', $credentials['identifiant'])
            ->first();

        // Vérification toujours effectuée, même sans compte, pour ne pas révéler par le temps de
        // réponse qu'un identifiant existe.
        $motDePasseValide = Hash::check($credentials['password'], $user?->password ?? self::HACHAGE_FICTIF);

        if (! $user || ! $motDePasseValide) {
            RateLimiter::hit($cleCompte, 60);
            RateLimiter::hit($cleIp, 60);
            JournalSecurite::connexionEchouee($user, $credentials['identifiant']);

            throw ValidationException::withMessages([
                'identifiant' => "Ces identifiants ne correspondent à aucun compte.",
            ]);
        }

        RateLimiter::clear($cleCompte);

        // Demande de compte rejetée : connexion limitée à la correction de la demande, où le motif est
        // affiché (voir DemandeCompteController) ; toute autre page y ramène (EnsureCompteActif).
        if ($user->demandeACorriger()) {
            Auth::login($user);
            $request->session()->regenerate();
            JournalSecurite::enregistrer('connexion_reussie', 'info', "Connexion de {$user->name} pour corriger sa demande de compte rejetée", $user);
            AccesTalents::synchroniser($user);

            return redirect()->route('demande-compte.edit');
        }

        // Identifiants exacts mais compte non actif : refus tracé au journal de sécurité.
        if (! $user->isActive()) {
            $etat = $user->role === 'federation' && $user->status === 'pending' ? 'compte en attente de validation' : 'compte désactivé';
            JournalSecurite::enregistrer('connexion_refusee', 'info', "Connexion refusée pour {$user->name} : {$etat}", $user, [], $credentials['identifiant']);
        }

        if ($user->role === 'federation' && $user->status === 'pending') {
            throw ValidationException::withMessages([
                'identifiant' => "Votre compte est en attente de validation par la DSHN : vous pourrez vous connecter dès qu’il sera activé.",
            ]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'identifiant' => "Votre compte est désactivé. Contactez l'administrateur de la plateforme.",
            ]);
        }

        // Hachage remis au niveau de sécurité actuel (coût bcrypt relevé, algorithme changé...).
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => Hash::make($credentials['password'])])->save();
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        // Mot de passe temporaire (accès de secours), publié ou trop faible : à changer avant tout le reste.
        if ($user->mot_de_passe_a_changer) {
            $request->session()->put(\App\Http\Middleware\ExigerChangementMotDePasse::CLE, true);
        } elseif (self::motDePasseAChanger($credentials['password'])) {
            $request->session()->put(\App\Http\Middleware\ExigerChangementMotDePasse::CLE, true);
            JournalSecurite::enregistrer('mot_de_passe_a_changer', 'critique', "{$user->name} s'est connecté avec un mot de passe public ou trop faible : changement exigé", $user);
        }
        JournalSecurite::enregistrer('connexion_reussie', 'info', "Connexion de {$user->name}", $user);

        // Rôle du portail « Suivi des talents » déduit du rôle Quitus, puis choix du portail
        // (Quitus ou Suivi des talents) pour les comptes qui ont accès aux deux.
        AccesTalents::synchroniser($user);
        $request->session()->put('talents.synchro', $user->role.'|'.$user->status);

        return redirect()->intended(route(portail_accueil($user)));
    }

    /** Anciens mots de passe par défaut, publiés dans l'historique du dépôt : considérés comme compromis. */
    private const MOTS_DE_PASSE_PUBLICS = ['Admin@2026', 'password', 'Test@2026'];

    private static function motDePasseAChanger(string $motDePasse): bool
    {
        // Mot de passe publié : partout. Mot de passe trop faible pour la règle actuelle : en production
        // (en développement et en test, des comptes fictifs aux mots de passe simples restent utilisables).
        return in_array($motDePasse, self::MOTS_DE_PASSE_PUBLICS, true)
            || (app()->isProduction() && \Illuminate\Support\Facades\Validator::make(['p' => $motDePasse], ['p' => [Password::defaults()]])->fails());
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'federation_name' => ['required', 'string', 'max:255', ...User::REGLE_TEXTE_OFFICIEL],
            'arrete_numero' => ['required', 'string', 'max:255', ...User::REGLE_TEXTE_OFFICIEL, 'unique:users,arrete_numero'],
            'arrete_date' => ['required', 'date', 'before_or_equal:today'],
            // PDF de l'arrêté de validation du MSJE : la DSHN l'ouvre avant de valider le compte.
            'arrete_fichier' => ['required', ...User::REGLE_ARRETE_FICHIER],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            // Messages courts : ce qui ne va pas, et comment le corriger (les mêmes que dans le navigateur).
            ...User::MESSAGES_DEMANDE_COMPTE,
            'arrete_numero.unique' => 'Ce numéro d’arrêté a déjà un compte : connectez-vous, ou contactez la DSHN.',
            'email.required' => 'Indiquez votre adresse e-mail.',
            'email.email' => 'Adresse incomplète : elle doit ressembler à nom@exemple.bf.',
            'email.unique' => 'Cette adresse a déjà un compte : connectez-vous, ou utilisez « Mot de passe oublié ».',
        ]);

        // Rangé à part, hors de l'espace public ; ouvert seulement par la DSHN et l'administration.
        $arrete = $request->file('arrete_fichier')->store(User::DOSSIER_ARRETES, 'local');

        try {
            $user = User::create([
                'name' => $data['federation_name'],
                'federation_name' => $data['federation_name'],
                'arrete_numero' => $data['arrete_numero'],
                'arrete_date' => $data['arrete_date'],
                'arrete_fichier' => $arrete,
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => 'federation',
                'status' => 'pending',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($arrete);

            throw $e;
        }

        ActivityLog::record(
            'created',
            "La fédération {$user->federation_name} a demandé la création de son compte",
            $user->id,
            $user->federation_name,
            sujet: $user
        );

        return redirect()->route('login')->with(
            'status',
            "Votre demande de compte a été enregistrée. Elle sera examinée par la DSHN avant activation."
        );
    }

    public function logout(Request $request)
    {
        if ($request->user()) {
            JournalSecurite::enregistrer('deconnexion', 'info', "Déconnexion de {$request->user()->name}", $request->user());
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
