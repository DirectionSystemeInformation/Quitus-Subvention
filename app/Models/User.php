<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Talents\Federation as FederationTalents;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /** PDF des arrêtés de validation du MSJE joints aux demandes de compte (disque privé « local »). */
    public const DOSSIER_ARRETES = 'federations/arretes';

    /** Règle et messages du PDF de l'arrêté (inscription, correction de la demande, modification par la DSHN). */
    public const REGLE_ARRETE_FICHIER = ['file', 'mimes:pdf', 'max:5120'];

    public const MESSAGES_ARRETE_FICHIER = [
        'arrete_fichier.required' => 'Joignez l’arrêté scanné en PDF.',
        'arrete_fichier.uploaded' => 'Le PDF n’a pas pu être envoyé : réessayez avec un fichier plus léger (5 Mo maximum).',
        'arrete_fichier.file' => 'Le PDF n’a pas pu être envoyé : sélectionnez-le de nouveau.',
        'arrete_fichier.mimes' => 'Le fichier doit être un PDF.',
        'arrete_fichier.max' => 'Le PDF dépasse 5 Mo : réduisez-le, ou scannez-le en qualité plus basse.',
    ];

    /**
     * Signes acceptés dans la dénomination et le numéro d'arrêté d'une demande de compte (liste de
     * caractères autorisés) : lettres et accents, chiffres, espaces, tirets, apostrophes et guillemets
     * de toutes formes (Word et les téléphones les changent d'eux-mêmes : – ’ « »), . , : & / + ° _ ( ).
     * Tout autre signe (= < > % ; * …) est refusé ; le premier est une lettre ou un chiffre.
     *
     * Le navigateur applique la même liste avant l'envoi (attribut data-signes-acceptes des deux
     * formulaires, lu par verification-formulaires.js) : son écriture doit rester valable en JavaScript.
     */
    public const SIGNES_ACCEPTES = '\p{L}\p{M}\p{N}\s\p{Pd}\p{Pi}\p{Pf}−\'´".,:&\/+°_()';

    public const REGLE_TEXTE_OFFICIEL = ['regex:/^[\p{L}\p{N}]['.self::SIGNES_ACCEPTES.']*$/u'];

    /** Messages de la demande de compte, à l'inscription comme à la correction après un rejet. */
    public const MESSAGES_DEMANDE_COMPTE = [
        'federation_name.required' => 'Indiquez le nom de votre fédération.',
        'federation_name.regex' => 'Un signe n’est pas accepté : gardez les lettres, les chiffres et la ponctuation courante, en commençant par une lettre ou un chiffre.',
        'arrete_numero.required' => 'Indiquez le numéro de l’arrêté, par exemple 2024-0123/MSJE/SG.',
        'arrete_numero.regex' => 'Un signe n’est pas accepté : écrivez le numéro comme dans cet exemple, 2024-0123/MSJE/SG.',
        'arrete_date.required' => 'Indiquez la date de l’arrêté.',
        'arrete_date.date' => 'Date non reconnue : choisissez-la dans le calendrier.',
        'arrete_date.before_or_equal' => 'La date de l’arrêté ne peut pas être dans le futur.',
        ...self::MESSAGES_ARRETE_FICHIER,
    ];

    private ?FederationTalents $federationTalentsResolue = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
        'federation_name',
        'arrete_numero',
        'arrete_date',
        'arrete_fichier',
        'rejection_reason',
        'talent_federation_id',
        'telephone',
        'fonction',
        'talent_preferences',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mot_de_passe_a_changer' => 'boolean',
            'arrete_date' => 'date',
            'demande_corrigee_at' => 'datetime',
            'talent_preferences' => 'array',
        ];
    }

    /**
     * Demande de compte rejetée par la DSHN : la fédération peut se connecter, mais seulement pour la
     * corriger et la renvoyer (voir EnsureCompteActif et DemandeCompteController).
     */
    public function demandeACorriger(): bool
    {
        return $this->role === 'federation' && $this->status === 'rejected';
    }

    public function isFederation(): bool
    {
        return $this->role === 'federation';
    }

    // Vrai aussi pour l'administration : elle reprend les écrans de traitement de la DSHN.
    public function isDshn(): bool
    {
        return in_array($this->role, ['dshn', 'admin', 'superadmin'], true);
    }

    /**
     * Espace /admin : l'administrateur métier (« admin ») et le super administrateur (« superadmin »).
     * Le super administrateur y consulte les écrans métier sans les modifier (ConsultationSuperAdmin) ;
     * le volet Administration (comptes, journal, statistiques, sécurité, sauvegardes) n'est qu'à lui.
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'superadmin'], true);
    }

    /** Administrateur métier du ministère : toutes les actions métier, aucune action technique. */
    public function isAdminMetier(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Super administrateur : techniciens chargés de la maintenance. Sécurité, sauvegardes, journaux
     * complets et leurs exports, accès de secours aux comptes des administrateurs métier ;
     * écrans métier en consultation seulement.
     */
    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    public function isDg(): bool
    {
        return $this->role === 'dg';
    }

    public function isComiteArbitrage(): bool
    {
        return $this->role === 'comite_arbitrage';
    }

    public function isMinistre(): bool
    {
        return $this->role === 'ministre';
    }

    public function isDgf(): bool
    {
        return $this->role === 'dgf';
    }

    public function isCampaignActor(): bool
    {
        return $this->isDshn() || $this->isDg() || $this->isComiteArbitrage() || $this->isMinistre();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function reports()
    {
        return $this->hasMany(Report::class);
    }

    public function activities()
    {
        return $this->hasMany(FederationActivity::class);
    }

    public function campaignAllocations()
    {
        return $this->hasMany(CampaignAllocation::class);
    }

    // ---- Portail « Suivi des talents » ----

    /** Compte complémentaire du suivi des talents (DTN, médecin...) : pas d'accès à Quitus. */
    public function isComptesTalents(): bool
    {
        return $this->role === 'talents';
    }

    public function aAccesQuitus(): bool
    {
        return ! $this->isComptesTalents();
    }

    public function aAccesTalents(): bool
    {
        return $this->isActive() && $this->roles->isNotEmpty();
    }

    /** Ministère, administrateurs, observateurs nationaux : vision sur toutes les fédérations. */
    public function aAccesNational(): bool
    {
        return $this->can('acces.national');
    }

    /** Fédération du suivi des talents : la sienne pour un compte fédération, celle de rattachement sinon. */
    public function federationTalents(): ?FederationTalents
    {
        return $this->federationTalentsResolue ??= $this->isFederation()
            ? FederationTalents::where('user_id', $this->id)->first()
            : ($this->talent_federation_id ? FederationTalents::find($this->talent_federation_id) : null);
    }

    /**
     * Fédération à laquelle limiter les données. 0 = aucune : un compte sans fédération
     * ni accès national ne voit rien, plutôt que tout.
     */
    public function federationCloisonnee(): int
    {
        return (int) $this->federationTalents()?->id;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\ResetPasswordNotification($token));
    }
}
