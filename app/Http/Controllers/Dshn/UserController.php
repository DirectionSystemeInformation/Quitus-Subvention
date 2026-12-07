<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    private const ROLES = ['dshn', 'admin', 'dg', 'comite_arbitrage', 'ministre', 'dgf'];

    private const ROLE_LABELS = [
        'dshn' => 'agent DSHN',
        'admin' => 'administrateur',
        'dg' => 'Directeur Général',
        'comite_arbitrage' => "Comité d'arbitrage budgétaire",
        'ministre' => 'Ministre',
        'dgf' => 'DGF',
    ];

    public function index()
    {
        $users = User::whereIn('role', self::ROLES)->orderBy('name')->get();

        return view('dshn.users', compact('users'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(self::ROLES)],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'status' => 'active',
        ]);

        \App\Support\JournalSecurite::enregistrer('compte_cree', 'avertissement', 'Compte '.self::ROLE_LABELS[$data['role']]." créé : {$user->email}", Auth::user(), ['compte_id' => $user->id, 'role' => $data['role']]);

        ActivityLog::record(
            'created',
            "a créé le compte {$user->name} (".self::ROLE_LABELS[$data['role']].')',
            $user->id,
            $user->name,
            sujet: $user
        );

        return back()->with('status', 'Compte créé.');
    }

    public function update(Request $request, User $user)
    {
        abort_unless(in_array($user->role, self::ROLES, true), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(self::ROLES)],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ]);

        if ($user->id === Auth::id() && $data['role'] !== 'admin') {
            return back()->withErrors(['role' => 'Vous ne pouvez pas retirer vos propres droits administrateur.']);
        }

        $changes = [];
        if ($user->name !== $data['name']) $changes[] = 'nom';
        if ($user->email !== $data['email']) $changes[] = 'email';
        if ($user->role !== $data['role']) $changes[] = 'rôle';
        if (! empty($data['password'])) $changes[] = 'mot de passe';

        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->role = $data['role'];

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $modifications = ActivityLog::modifications($user, ['name' => 'Nom', 'email' => 'E-mail', 'role' => 'Rôle', 'password' => 'Mot de passe']);
        $user->save();

        if (in_array('rôle', $changes, true) || in_array('mot de passe', $changes, true)) {
            \App\Support\JournalSecurite::enregistrer('droits_modifies', in_array('rôle', $changes, true) ? 'critique' : 'avertissement', "Compte {$user->email} modifié (".implode(', ', $changes).')', Auth::user(), ['compte_id' => $user->id, 'role' => $user->role]);
        }

        if (! empty($data['password']) && $user->id !== Auth::id()) {
            \App\Support\SessionsUtilisateur::fermerAutres($user);
        }

        if (! empty($changes)) {
            ActivityLog::record(
                'updated',
                "a modifié le compte {$user->name} (" . implode(', ', $changes) . ')',
                $user->id,
                $user->name,
                sujet: $user,
                details: ['modifications' => $modifications]
            );
        }

        return back()->with('status', 'Compte mis à jour.');
    }

    /**
     * Accès de secours (super administrateur) : réactive le compte d'un administrateur métier, ferme
     * ses sessions et lui attribue un mot de passe temporaire, à changer à sa prochaine connexion.
     */
    public function secours(User $user)
    {
        abort_unless($user->isAdminMetier(), 404);

        $motDePasse = Str::password(13).'aA1';
        $etaitActif = $user->isActive();
        $user->forceFill(['status' => 'active', 'password' => Hash::make($motDePasse), 'mot_de_passe_a_changer' => true])->save();
        \App\Support\SessionsUtilisateur::fermerAutres($user);

        \App\Support\JournalSecurite::enregistrer('acces_secours', 'critique',
            "Accès de secours : compte {$user->email} débloqué et mot de passe temporaire attribué".($etaitActif ? '' : ' (compte réactivé)'),
            Auth::user(), ['compte_id' => $user->id]);
        ActivityLog::record('updated', "a débloqué le compte de {$user->name} (accès de secours)", $user->id, $user->name, sujet: $user);

        return back()->with('secours', ['nom' => $user->name, 'mot_de_passe' => $motDePasse]);
    }

    public function destroy(User $user)
    {
        abort_unless(in_array($user->role, self::ROLES, true), 404);

        if ($user->id === Auth::id()) {
            return back()->withErrors(['user' => 'Vous ne pouvez pas supprimer votre propre compte.']);
        }

        $name = $user->name;
        $id = $user->id;
        \App\Support\JournalSecurite::enregistrer('compte_supprime', 'critique', "Compte supprimé : {$user->email} ({$user->role})", Auth::user(), ['compte_id' => $id]);
        $user->delete();

        ActivityLog::record('deleted', "a supprimé le compte {$name}", $id, $name, sujet: $user);

        return back()->with('status', 'Compte supprimé.');
    }
}
