<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Passage d'une campagne dans une étape du circuit (voir HistoriqueEtapes). */
class CampagneEtape extends Model
{
    protected $table = 'campagne_etapes';

    protected $fillable = ['campaign_id', 'etape', 'debut', 'fin'];

    protected function casts(): array
    {
        return ['etape' => 'integer', 'debut' => 'datetime', 'fin' => 'datetime'];
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }
}
