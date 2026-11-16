<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fermeture des sessions d'un compte, après un changement ou une réinitialisation
 * de mot de passe : une personne qui connaissait l'ancien mot de passe (ou qui a
 * volé un cookie « se souvenir de moi ») perd immédiatement son accès.
 */
final class SessionsUtilisateur
{
    public static function fermerAutres(User $user, ?string $sessionAConserver = null): void
    {
        // Invalide les cookies « se souvenir de moi » déjà émis.
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        // Annule tout lien de réinitialisation du mot de passe encore valable.
        \Illuminate\Support\Facades\Password::broker()->deleteToken($user);

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($sessionAConserver, fn ($q) => $q->where('id', '!=', $sessionAConserver))
                ->delete();
        }
    }
}
