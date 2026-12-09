<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const NIVEAUX = ['info' => 'Information', 'avertissement' => 'Avertissement', 'critique' => 'Critique'];

    public const TYPES = [
        'connexion_reussie' => 'Connexion réussie',
        'connexion_echouee' => 'Connexion échouée',
        'connexion_bloquee' => 'Connexion bloquée (trop de tentatives)',
        'connexion_refusee' => 'Connexion refusée (compte en attente ou désactivé)',
        'attaque_force_brute' => 'Attaque par force brute probable',
        'deconnexion' => 'Déconnexion',
        'compte_inactif_deconnecte' => 'Compte inactif déconnecté',
        'acces_refuse' => 'Accès refusé (403)',
        'jeton_csrf_invalide' => 'Formulaire expiré ou falsifié (419)',
        'limite_depassee' => 'Trop de requêtes (429)',
        'reinitialisation_demandee' => 'Lien de réinitialisation demandé',
        'mot_de_passe_reinitialise' => 'Mot de passe réinitialisé',
        'mot_de_passe_modifie' => 'Mot de passe modifié',
        'mot_de_passe_a_changer' => 'Mot de passe public ou trop faible (changement exigé)',
        'mot_de_passe_confirme' => 'Mot de passe confirmé (zone sensible)',
        'confirmation_echouee' => 'Confirmation de mot de passe échouée',
        'compte_cree' => 'Compte créé',
        'droits_modifies' => 'Droits modifiés',
        'compte_supprime' => 'Compte supprimé',
        'adresse_connexion_modifiee' => 'Adresse de connexion d’une fédération modifiée',
        'acces_secours' => 'Accès de secours (compte administrateur débloqué)',
        'ip_non_autorisee' => 'Accès administrateur depuis une adresse non autorisée',
    ];

    protected $fillable = ['type', 'niveau', 'user_id', 'identifiant', 'ip', 'user_agent', 'url', 'description', 'details'];

    protected $casts = ['details' => 'array', 'created_at' => 'datetime'];

    /** Nombre de fois où l'événement s'est produit (refus répétés regroupés sur une heure). */
    public function occurrences(): int
    {
        return (int) ($this->details['occurrences'] ?? 1);
    }

    /** Total d'occurrences d'une requête (les lignes regroupées comptent pour leur nombre réel). */
    public static function totalOccurrences($requete): int
    {
        return (int) (clone $requete)->get(['details'])->sum(fn (self $e) => $e->occurrences());
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function libelleType(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Conservation : un an (php artisan model:prune, planifié chaque jour). */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subYear());
    }
}
