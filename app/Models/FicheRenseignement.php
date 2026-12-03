<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Fiche de renseignement d'une fédération pour une année : évaluation annuelle
 * d'exécution de son programme d'activités (modèle DSHN).
 *
 * Statuts : brouillon → soumise → validee, ou a_corriger (motif de la DSHN).
 * La fédération modifie un brouillon ou une fiche à corriger ; la DSHN peut
 * modifier la fiche à tout moment (dernier auteur enregistré).
 */
class FicheRenseignement extends Model
{
    protected $table = 'fiches_renseignement';

    protected $fillable = ['user_id', 'annee', 'statut', 'donnees', 'motif_correction', 'submitted_at', 'validated_by', 'validated_at', 'updated_by'];

    public const NIVEAUX = ['zonales' => 'Zonales', 'continentales' => 'Continentales', 'internationales' => 'Internationales', 'mondiales' => 'Mondiales'];

    public const METAUX = ['or' => 'Or', 'argent' => 'Argent', 'bronze' => 'Bronze'];

    public const EXECUTION = [
        'programmees' => 'Activités programmées',
        'realisees' => 'Activités programmées et réalisées',
        'hors_programme' => 'Activités réalisées hors programme',
        'non_realisees' => 'Activités programmées non réalisées',
    ];

    public const INSTANCES = ['ben' => 'Réunions du BEN', 'dtn' => 'Réunions de la DTN', 'conseil_gestion' => 'Conseil de gestion', 'assemblee_generale' => 'Assemblée générale'];

    public const STATUTS = [
        'brouillon' => 'Brouillon',
        'soumise' => 'Soumise à la DSHN',
        'a_corriger' => 'À corriger',
        'validee' => 'Validée',
    ];

    protected function casts(): array
    {
        return [
            'annee' => 'integer',
            'donnees' => 'array',
            'submitted_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    public function federation()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function validatedBy()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Chemins de tous les champs chiffrés de la fiche (notation pointée). */
    public static function champsChiffres(): array
    {
        $champs = [];
        foreach (array_keys(self::EXECUTION) as $ligne) {
            foreach (['nat', 'inter'] as $portee) {
                $champs[] = "execution.$ligne.$portee";
            }
        }
        foreach (['subvention', 'fonds_propres', 'apport_partenaires', 'nb_partenaires'] as $champ) {
            $champs[] = "financements.$champ";
        }
        foreach (array_keys(self::NIVEAUX) as $niveau) {
            $champs[] = "performance.competitions.$niveau";
            foreach (array_keys(self::METAUX) as $metal) {
                $champs[] = "performance.medailles.$niveau.$metal";
                $champs[] = "performance.medailles_genre.$niveau.$metal.g";
                $champs[] = "performance.medailles_genre.$niveau.$metal.f";
            }
        }
        foreach (array_keys(self::INSTANCES) as $instance) {
            $champs[] = "gouvernance.instances.$instance";
        }
        foreach (['formations', 'passages_grade'] as $groupe) {
            $champs[] = "gouvernance.$groupe.hommes";
            $champs[] = "gouvernance.$groupe.femmes";
        }

        return $champs;
    }

    /** Champs texte de la fiche. */
    public const CHAMPS_TEXTE = ['financements.partenaires', 'contraintes', 'observations'];

    public function valeur(string $chemin): mixed
    {
        return Arr::get($this->donnees ?? [], $chemin);
    }

    private function nombre(string $chemin): float
    {
        return (float) ($this->valeur($chemin) ?? 0);
    }

    public function totalExecution(string $ligne): float
    {
        return $this->nombre("execution.$ligne.nat") + $this->nombre("execution.$ligne.inter");
    }

    /** Taux de réalisation : activités programmées et réalisées / activités programmées. */
    public function tauxRealisation(): ?float
    {
        $programmees = $this->totalExecution('programmees');

        return $programmees > 0 ? round($this->totalExecution('realisees') / $programmees * 100, 1) : null;
    }

    public function montantTotal(): float
    {
        return $this->nombre('financements.subvention') + $this->nombre('financements.fonds_propres') + $this->nombre('financements.apport_partenaires');
    }

    /** Taux d'autofinancement : (fonds propres + apport des partenaires) / montant total. */
    public function tauxAutofinancement(): ?float
    {
        $total = $this->montantTotal();

        return $total > 0 ? round(($this->nombre('financements.fonds_propres') + $this->nombre('financements.apport_partenaires')) / $total * 100, 1) : null;
    }

    public function totalMedailles(?string $metal = null): int
    {
        $total = 0;
        foreach (array_keys(self::NIVEAUX) as $niveau) {
            foreach ($metal ? [$metal] : array_keys(self::METAUX) as $m) {
                $total += (int) $this->nombre("performance.medailles.$niveau.$m");
            }
        }

        return $total;
    }

    /** Médailles pondérées par niveau (zonale 1 … mondiale 4), comme dans l'aide à la pondération. */
    public function pointsMedailles(): float
    {
        return (float) collect(\App\Support\PropositionPonderation::POIDS_MEDAILLES)
            ->map(fn (int $poids, string $niveau) => $poids * collect(array_keys(self::METAUX))->sum(fn ($metal) => $this->nombre("performance.medailles.$niveau.$metal")))
            ->sum();
    }

    /** Médailles continentales, internationales et mondiales. */
    public function medaillesHorsZone(): int
    {
        return (int) collect(['continentales', 'internationales', 'mondiales'])
            ->sum(fn ($niveau) => collect(array_keys(self::METAUX))->sum(fn ($metal) => $this->nombre("performance.medailles.$niveau.$metal")));
    }

    /** Médailles par sexe déclarées dans le détail par genre : ['f' => …, 'g' => …]. */
    public function medaillesParGenre(): array
    {
        $total = ['f' => 0, 'g' => 0];
        foreach (array_keys(self::NIVEAUX) as $niveau) {
            foreach (array_keys(self::METAUX) as $metal) {
                foreach (['f', 'g'] as $genre) {
                    $total[$genre] += (int) $this->nombre("performance.medailles_genre.$niveau.$metal.$genre");
                }
            }
        }

        return $total;
    }

    public function totalCompetitions(): int
    {
        return (int) collect(array_keys(self::NIVEAUX))->sum(fn ($niveau) => $this->nombre("performance.competitions.$niveau"));
    }

    public function modifiableParFederation(): bool
    {
        return in_array($this->statut, ['brouillon', 'a_corriger'], true);
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    /** « Fiche soumise à la DSHN le 27/11/2026 », « Fiche validée par la DSHN le … » (pied du PDF, consultation). */
    public function phraseStatut(): string
    {
        $date = fn ($d) => $d ? ' le '.$d->format('d/m/Y') : '';

        return match ($this->statut) {
            'soumise' => 'Fiche soumise à la DSHN'.$date($this->submitted_at),
            'validee' => 'Fiche validée par la DSHN'.$date($this->validated_at),
            'a_corriger' => 'Fiche à corriger'.($this->submitted_at ? ' (soumise le '.$this->submitted_at->format('d/m/Y').')' : ''),
            default => 'Fiche en brouillon',
        };
    }
}
