<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Comptes initiaux de la plateforme.
     *
     * Sécurité : aucun mot de passe n'est écrit dans le code (il serait public dans le dépôt Git).
     * Un mot de passe aléatoire est généré et affiché UNE SEULE FOIS à la création du compte ;
     * un compte existant n'est jamais modifié (relancer db:seed ne réinitialise rien).
     */
    public function run(): void
    {
        foreach ([
            ['admin@sports.gov.bf', 'Administrateur Principal', 'admin'],
            ['dshn@sports.gov.bf', 'Agent DSHN', 'dshn'],
        ] as [$email, $nom, $role]) {
            if (User::where('email', $email)->exists()) {
                continue;
            }

            $motDePasse = self::motDePasseAleatoire();
            User::create(['email' => $email, 'name' => $nom, 'password' => $motDePasse, 'role' => $role, 'status' => 'active']);
            $this->command?->warn("Compte {$role} créé : {$email} / {$motDePasse}  (à noter maintenant et à changer à la première connexion)");
        }

        if (\App\Models\CanvasAxe::count() === 0) {
            $this->call(CanvasStructureSeeder::class);
        }
    }

    /** 16 caractères conformes à la politique de mot de passe (majuscule, minuscule, chiffre, symbole). */
    private static function motDePasseAleatoire(): string
    {
        return Str::password(13).'aA1';
    }
}
