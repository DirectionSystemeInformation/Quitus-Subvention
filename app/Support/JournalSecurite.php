<?php

namespace App\Support;

use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Enregistre les événements de sécurité en base (consultables par l'administrateur) et dans
 * storage/logs/securite-AAAA-MM-JJ.log (exploitable par les outils de supervision du serveur).
 * Ne journalise jamais de mot de passe ni de jeton.
 */
final class JournalSecurite
{
    /** Au-delà de ce nombre d'échecs de connexion depuis une même adresse en 10 minutes : alerte critique. */
    private const SEUIL_FORCE_BRUTE = 10;

    /**
     * Refus répétitifs (un robot peut en provoquer des milliers) : une seule ligne par heure pour
     * un même type, une même adresse IP et un même compte, avec un compteur d'occurrences.
     */
    private const REGROUPES = ['acces_refuse', 'limite_depassee', 'jeton_csrf_invalide'];

    public static function enregistrer(string $type, string $niveau, string $description, ?User $user = null, array $details = [], ?string $identifiant = null): void
    {
        $request = request();
        $ligne = [
            'type' => $type,
            'niveau' => $niveau,
            'user_id' => $user?->id,
            'identifiant' => $identifiant !== null ? Str::limit($identifiant, 250, '') : null,
            'ip' => $request?->ip(),
            'user_agent' => Str::limit((string) $request?->userAgent(), 250, ''),
            'url' => Str::limit($request?->method().' '.$request?->path(), 500, ''),
            'description' => Str::limit($description, 250, ''),
            'details' => $details ?: null,
        ];

        // Le journal de sécurité ne doit jamais faire échouer la requête de l'utilisateur.
        try {
            if (in_array($type, self::REGROUPES, true)) {
                $cle = 'securite:regroupe:'.sha1($type.'|'.$ligne['ip'].'|'.$ligne['user_id'].'|'.now()->format('YmdH'));
                $existant = ($id = Cache::get($cle)) ? SecurityEvent::find($id) : null;
                if ($existant) {
                    $existant->details = array_merge($existant->details ?? [], [
                        'occurrences' => (int) ($existant->details['occurrences'] ?? 1) + 1,
                        'derniere' => now()->format('H:i:s'),
                        'derniere_url' => $ligne['url'],
                    ]);
                    $existant->save();

                    return; // déjà signalé dans le fichier journal pour cette heure
                }
                Cache::put($cle, SecurityEvent::create($ligne)->id, now()->endOfHour());
            } else {
                SecurityEvent::create($ligne);
            }
        } catch (Throwable $e) {
            Log::channel('securite')->error('Journal de sécurité indisponible : '.$e->getMessage());
        }

        Log::channel('securite')->log(match ($niveau) { 'critique' => 'critical', 'avertissement' => 'warning', default => 'info' },
            $description, array_filter([...$ligne, 'description' => null]));
    }

    /** Échec de connexion, avec détection d'une attaque par force brute sur l'adresse IP. */
    public static function connexionEchouee(?User $user, string $identifiant): void
    {
        self::enregistrer('connexion_echouee', 'avertissement', 'Échec de connexion pour « '.Str::limit($identifiant, 80).' »', $user, [], $identifiant);

        $ip = (string) request()?->ip();
        $cle = 'securite:echecs:'.$ip;
        $echecs = Cache::increment($cle);
        if ($echecs === 1) {
            Cache::put($cle, 1, now()->addMinutes(10));
        }
        if ($echecs === self::SEUIL_FORCE_BRUTE) {
            self::enregistrer('attaque_force_brute', 'critique', "{$echecs} échecs de connexion en moins de 10 minutes depuis l'adresse {$ip}", null, ['echecs' => $echecs]);
        }
    }
}
