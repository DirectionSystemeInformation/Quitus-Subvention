<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Session de dépôt d'un document (programme budgétisé d'une année) : la DSHN
 * fixe la date d'ouverture et la date de clôture. Hors session, la saisie est
 * fermée, sauf ouverture exceptionnelle de l'administration.
 */
class SessionDepot extends Model
{
    protected $table = 'sessions_depot';

    protected $fillable = ['type', 'annee', 'ouvre_le', 'ferme_le', 'created_by'];

    protected function casts(): array
    {
        return [
            'annee' => 'integer',
            'ouvre_le' => 'date',
            'ferme_le' => 'date',
        ];
    }

    public function estOuverte(): bool
    {
        return today()->betweenIncluded($this->ouvre_le, $this->ferme_le);
    }

    public function estAVenir(): bool
    {
        return today()->lt($this->ouvre_le);
    }

    /** « ouverte jusqu’au 31/01/2027 », « ouvre le 01/12/2026 », « close depuis le 31/01/2027 ». */
    public function etat(): string
    {
        return match (true) {
            $this->estOuverte() => 'ouverte jusqu’au '.$this->ferme_le->format('d/m/Y'),
            $this->estAVenir() => 'ouvre le '.$this->ouvre_le->format('d/m/Y'),
            default => 'close depuis le '.$this->ferme_le->format('d/m/Y'),
        };
    }
}
