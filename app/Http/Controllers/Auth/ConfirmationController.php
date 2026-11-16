<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\JournalSecurite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Re-saisie du mot de passe avant une action sensible (voir ConfirmerMotDePasse). */
class ConfirmationController extends Controller
{
    public function show()
    {
        return view('auth.confirmer-mot-de-passe');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:255']]);
        $user = $request->user();

        if (! Hash::check($data['password'], $user->password)) {
            JournalSecurite::enregistrer('confirmation_echouee', 'avertissement', "Confirmation de mot de passe échouée pour {$user->name}", $user);

            throw ValidationException::withMessages(['password' => 'Mot de passe incorrect.']);
        }

        $request->session()->put('auth.password_confirmed_at', time());
        $request->session()->regenerate();
        JournalSecurite::enregistrer('mot_de_passe_confirme', 'info', "{$user->name} a confirmé son mot de passe pour une zone sensible", $user);

        return redirect()->intended(route(home_route_name($user)));
    }
}
