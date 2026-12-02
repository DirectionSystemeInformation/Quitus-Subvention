<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Journal d'activité (traçabilité) : qui a fait quoi, sur quel élément, quand, depuis quelle adresse.
 */
class ActivityLog extends Model
{
    protected $fillable = [
        'causer_id',
        'causer_name',
        'subject_id',
        'subject_type',
        'subject_name',
        'federation_id',
        'action',
        'description',
        'ip',
        'details',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /** Types d'éléments suivis par le journal. */
    public const TYPES = [
        'activite' => 'Activité',
        'piece' => 'Pièce justificative',
        'document' => 'Rapport ou programme',
        'federation' => 'Fédération',
        'compte' => 'Compte agent',
        'campagne' => 'Campagne',
        'quitus' => 'Quitus',
        'fiche' => 'Fiche de renseignement',
        'session' => 'Session de dépôt',
        'parametre' => 'Paramètre',
        'export' => 'Export',
    ];

    public function causer()
    {
        return $this->belongsTo(User::class, 'causer_id');
    }

    public function federation()
    {
        return $this->belongsTo(User::class, 'federation_id');
    }

    /**
     * Enregistre une action. $sujet (facultatif) précise l'élément concerné : son type, son identifiant
     * et la fédération à laquelle il se rattache sont déduits automatiquement. $details : informations
     * complémentaires, par exemple ['modifications' => [champ => ['avant' => ..., 'apres' => ...]]].
     */
    public static function record(string $action, string $description, ?int $subjectId = null, ?string $subjectName = null, ?Model $sujet = null, array $details = []): self
    {
        $causer = Auth::user();
        $cle = $sujet?->getKey(); // un paramètre a une clé texte : pas d'identifiant numérique

        return self::create([
            'causer_id' => $causer?->id,
            'causer_name' => $causer?->name,
            'subject_id' => is_numeric($cle) ? (int) $cle : $subjectId,
            'subject_type' => $sujet ? self::typeDe($sujet) : null,
            'subject_name' => $subjectName,
            'federation_id' => $sujet ? self::federationDe($sujet) : null,
            'action' => $action,
            'description' => $description,
            'ip' => request()?->ip(),
            'details' => $details ?: null,
        ]);
    }

    /**
     * Même enregistrement, mais sans jamais faire échouer la requête (consultations, exports) :
     * une panne du journal ne doit pas empêcher de télécharger une pièce.
     */
    public static function tracer(string $action, string $description, ?Model $sujet = null, ?string $subjectName = null, array $details = []): void
    {
        try {
            self::record($action, $description, null, $subjectName, $sujet, $details);
        } catch (Throwable $e) {
            Log::warning('Journal d\'activité indisponible : '.$e->getMessage());
        }
    }

    /**
     * Valeurs avant / après des champs modifiés d'un modèle, à appeler juste avant save().
     * Les champs secrets (mot de passe...) sont signalés comme modifiés, sans leur valeur.
     *
     * @param  array<string, string>  $libelles  champ => libellé lisible
     */
    public static function modifications(Model $modele, array $libelles): array
    {
        $secrets = ['password', 'remember_token'];
        $ecarts = [];
        foreach ($libelles as $champ => $libelle) {
            if (! $modele->isDirty($champ)) {
                continue;
            }
            $avant = $modele->getOriginal($champ);
            $apres = $modele->getAttribute($champ);
            $lisible = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('d/m/Y') : (is_scalar($v) || $v === null ? $v : json_encode($v));
            $ecarts[$libelle] = in_array($champ, $secrets, true)
                ? ['avant' => '•••', 'apres' => 'modifié']
                : ['avant' => $lisible($avant), 'apres' => $lisible($apres)];
        }

        return $ecarts;
    }

    /**
     * Valeur avant / après telle qu'affichée (journal, historique d'un dossier, export) : les valeurs
     * restent enregistrées brutes, seul l'affichage est mis en forme. Un montant « 1500000.00 »
     * devient « 1 500 000 FCFA » ; un nombre décimal « 85.50 », « 85,50 » ; une valeur vide, « - ».
     */
    public static function valeurLisible(string $champ, mixed $valeur): string
    {
        if ($valeur === null || $valeur === '') {
            return '-';
        }
        $montant = str_contains(mb_strtolower($champ), 'montant');
        // Décimal tel que l'enregistre un attribut « decimal:2 » ; ou nombre d'un champ montant.
        $nombre = (is_string($valeur) && preg_match('/^-?\d+\.\d{1,2}$/', $valeur))
            || ($montant && (is_int($valeur) || is_float($valeur) || (is_string($valeur) && preg_match('/^-?\d+$/', $valeur))));
        if (! $nombre) {
            return is_bool($valeur) ? ($valeur ? 'oui' : 'non') : (string) $valeur;
        }

        $n = (float) $valeur;
        $texte = number_format($n, floor($n) == $n ? 0 : 2, ',', ' ');

        return $montant ? $texte.' FCFA' : $texte;
    }

    public static function typeDe(Model $sujet): ?string
    {
        return match (true) {
            $sujet instanceof FederationActivity => 'activite',
            $sujet instanceof FederationActivityDocument => 'piece',
            $sujet instanceof Report => 'document',
            $sujet instanceof User => $sujet->role === 'federation' ? 'federation' : 'compte',
            $sujet instanceof Campaign => 'campagne',
            $sujet instanceof CampaignAllocation => 'quitus',
            $sujet instanceof FicheRenseignement => 'fiche',
            $sujet instanceof SessionDepot => 'session',
            $sujet instanceof Parametre => 'parametre',
            default => null,
        };
    }

    /** Fédération à laquelle se rattache l'élément (pour l'historique d'une fédération). */
    public static function federationDe(Model $sujet): ?int
    {
        return match (true) {
            $sujet instanceof User => $sujet->role === 'federation' ? $sujet->id : null,
            $sujet instanceof FederationActivityDocument => $sujet->activity?->user_id,
            $sujet instanceof FederationActivity, $sujet instanceof Report,
            $sujet instanceof CampaignAllocation, $sujet instanceof FicheRenseignement => $sujet->user_id,
            default => null,
        };
    }

    /**
     * Historique d'un dossier : les actions sur l'élément lui-même et, pour une activité, sur ses pièces.
     */
    public static function historique(Model $sujet, int $limite = 15): \Illuminate\Database\Eloquent\Collection
    {
        $type = self::typeDe($sujet);

        return self::query()->with('causer')
            ->where(function ($q) use ($sujet, $type) {
                $q->where('subject_type', $type)->where('subject_id', $sujet->getKey());
                if ($sujet instanceof FederationActivity) {
                    $q->orWhere(fn ($p) => $p->where('subject_type', 'piece')->whereIn('subject_id', $sujet->documents()->pluck('id')));
                }
            })
            ->latest()->orderByDesc('id')->take($limite)->get();
    }

    public function typeLibelle(): ?string
    {
        return self::TYPES[$this->subject_type] ?? null;
    }
}
