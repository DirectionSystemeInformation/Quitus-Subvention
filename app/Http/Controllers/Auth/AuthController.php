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

    public function showLogin()
    {
        return view('auth.login');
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

        // Identifiants exacts mais compte non actif : refus tracé au journal de sécurité.
        if (! $user->isActive()) {
            $etat = match (true) {
                $user->role === 'federation' && $user->status === 'pending' => 'compte en attente de validation',
                $user->role === 'federation' && $user->status === 'rejected' => 'demande de compte rejetée',
                default => 'compte désactivé',
            };
            JournalSecurite::enregistrer('connexion_refusee', 'info', "Connexion refusée pour {$user->name} : {$etat}", $user, [], $credentials['identifiant']);
        }

        if ($user->role === 'federation' && $user->status === 'pending') {
            throw ValidationException::withMessages([
                'identifiant' => "Votre compte est en attente de validation par la DSHN : vous pourrez vous connecter dès qu’il sera activé.",
            ]);
        }

        if ($user->role === 'federation' && $user->status === 'rejected') {
            $reason = $user->rejection_reason
                ? " Motif : {$user->rejection_reason}."
                : '';

            throw ValidationException::withMessages([
                'identifiant' => "Votre demande de compte a été rejetée.{$reason} Veuillez contacter la Direction du Sport de Haut Niveau.",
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
            'federation_name' => ['required', 'string', 'max:255'],
            'arrete_numero' => ['required', 'string', 'max:255', 'unique:users,arrete_numero'],
            'arrete_date' => ['required', 'date', 'before_or_equal:today'],
            // PDF de l'arrêté de validation du MSJE : la DSHN l'ouvre avant de valider le compte.
            'arrete_fichier' => ['required', 'file', 'mimes:pdf', 'max:5120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            // Messages courts : ce qui ne va pas, et comment le corriger (les mêmes que dans le navigateur).
            'federation_name.required' => 'Indiquez le nom de votre fédération.',
            'arrete_numero.required' => 'Indiquez le numéro de l’arrêté, par exemple 2024-0123/MSJE/SG.',
            'arrete_numero.unique' => 'Ce numéro d’arrêté a déjà un compte : connectez-vous, ou contactez la DSHN.',
            'arrete_date.required' => 'Indiquez la date de l’arrêté.',
            'arrete_date.date' => 'Date non reconnue : choisissez-la dans le calendrier.',
            'arrete_date.before_or_equal' => 'La date de l’arrêté ne peut pas être dans le futur.',
            'arrete_fichier.required' => 'Joignez l’arrêté scanné en PDF.',
            'arrete_fichier.uploaded' => 'Le PDF n’a pas pu être envoyé : réessayez avec un fichier plus léger (5 Mo maximum).',
            'arrete_fichier.file' => 'Le PDF n’a pas pu être envoyé : sélectionnez-le de nouveau.',
            'arrete_fichier.mimes' => 'Le fichier doit être un PDF.',
            'arrete_fichier.max' => 'Le PDF dépasse 5 Mo : réduisez-le, ou scannez-le en qualité plus basse.',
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
