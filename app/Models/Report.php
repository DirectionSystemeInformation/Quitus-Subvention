<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $fillable = [
        'user_id',
        'type',
        'year',
        'file_path',
        'original_filename',
        'status',
        'rejection_reason',
        'corrections',
        'validated_by',
        'validated_at',
    ];

    protected function casts(): array
    {
        return [
            'validated_at' => 'datetime',
            'corrections' => 'array',
        ];
    }

    /** Types dont la DSHN peut signaler des lignes à corriger (la fédération saisit elle-même les lignes). */
    public const TYPES_CORRIGEABLES_PAR_LIGNE = ['programme_budgetise', 'programme_reamenage'];

    public function corrigeableParLigne(): bool
    {
        return in_array($this->type, self::TYPES_CORRIGEABLES_PAR_LIGNE, true);
    }

    /**
     * Lignes à corriger demandées au dernier renvoi, indexées par « sous-axe|numéro ».
     *
     * @return \Illuminate\Support\Collection<string, array{cle: string, sous_axe: string, sous_axe_label: ?string, numero: int, designation: ?string, montant: ?float, commentaire: string}>
     */
    public function lignesACorriger(): \Illuminate\Support\Collection
    {
        return collect($this->corrections['lignes'] ?? [])->keyBy('cle');
    }

    /** Motif du dernier renvoi, conservé même après un brouillon enregistré par la fédération. */
    public function motifCorrections(): ?string
    {
        return $this->corrections['motif'] ?? null;
    }

    /** Ancre HTML d'une ligne (« ligne-2-1-3 » pour « 2.1|3 »). */
    public static function ancreLigne(string $cle): string
    {
        return 'ligne-'.trim(preg_replace('/[^0-9A-Za-z]+/', '-', $cle), '-');
    }

    /** Clé d'une ligne : stable d'un enregistrement à l'autre du formulaire. */
    public static function cleLigne(BudgetLine $ligne): string
    {
        return $ligne->sous_axe_code.'|'.$ligne->numero_ligne;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function validator()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function budgetLines()
    {
        return $this->hasMany(BudgetLine::class);
    }

    public const TYPES = [
        'rapport_activite' => "Rapport d'activité",
        'programme_budgetise' => "Projet de programme d'activités budgétisé",
        'programme_reamenage' => "Programme d'activités budgétisé réaménagé",
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
