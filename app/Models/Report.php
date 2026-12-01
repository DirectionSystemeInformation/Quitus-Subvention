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
        'validated_by',
        'validated_at',
    ];

    protected function casts(): array
    {
        return [
            'validated_at' => 'datetime',
        ];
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
