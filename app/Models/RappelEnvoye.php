<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Trace d'un rappel automatique déjà envoyé (clé unique), pour ne pas le répéter. */
class RappelEnvoye extends Model
{
    protected $table = 'rappels_envoyes';

    public const UPDATED_AT = null;

    protected $fillable = ['cle', 'user_id'];

    public static function dejaEnvoye(string $cle): bool
    {
        return static::where('cle', $cle)->exists();
    }

    public static function marquer(string $cle, ?int $userId = null): void
    {
        static::query()->insertOrIgnore(['cle' => $cle, 'user_id' => $userId, 'created_at' => now()]);
    }
}
