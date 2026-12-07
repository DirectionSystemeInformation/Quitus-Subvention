<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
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
            // Super administrateur (techniciens) : journaux, sécurité, sauvegardes, accès de secours ; écrans métier en consultation.
            ['superadmin@sports.gov.bf', 'Super administrateur', 'superadmin'],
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

        // Portail « Suivi des talents » : rôles et permissions, listes de référence, fiches des fédérations
        // actives et rôles des comptes Quitus. Idempotent et sans données fictives (le jeu de démonstration n'est pas lancé).
        // La commande a besoin des événements des modèles (caches des permissions et des listes de référence vidés
        // à leur création, journal des talents), coupés par WithoutModelEvents dans ce seeder : ils sont rétablis
        // le temps de l'installation. Sans cela, une première installation échoue (« There is no permission named… »).
        $evenements = Model::getEventDispatcher();
        Model::setEventDispatcher(app('events'));
        try {
            $this->command ? $this->command->call('talents:installer') : Artisan::call('talents:installer');
        } finally {
            $evenements ? Model::setEventDispatcher($evenements) : Model::unsetEventDispatcher();
        }
    }

    /** 16 caractères conformes à la politique de mot de passe (majuscule, minuscule, chiffre, symbole). */
    private static function motDePasseAleatoire(): string
    {
        return Str::password(13).'aA1';
    }
}
