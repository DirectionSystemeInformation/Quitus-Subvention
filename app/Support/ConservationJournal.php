<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Parametre;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Conservation du journal d'activité : N années consultables dans la plateforme (10 par défaut,
 * réglable par l'administration), puis archivage dans un fichier CSV compressé par année
 * (storage/app/private/archives/journal-activite/) avant suppression de la base. Rien n'est perdu.
 */
final class ConservationJournal
{
    public const CLE = 'conservation_journal_annees';

    public const DEFAUT_ANNEES = 10;

    public const MIN_ANNEES = 1;

    public const MAX_ANNEES = 50;

    public const DOSSIER = 'archives/journal-activite';

    public static function annees(): int
    {
        return max(self::MIN_ANNEES, min(self::MAX_ANNEES, (int) Parametre::valeur(self::CLE, (string) self::DEFAUT_ANNEES)));
    }

    /** Date à partir de laquelle les lignes sont archivées. */
    public static function limite(): Carbon
    {
        return today()->subYears(self::annees())->startOfYear();
    }

    /**
     * Archive puis retire les lignes antérieures à la limite.
     *
     * @return array<int, array{annee: int, lignes: int, fichier: string}>
     */
    public static function archiver(bool $simuler = false): array
    {
        $limite = self::limite();
        $bilan = [];

        $annees = ActivityLog::where('created_at', '<', $limite)->get(['created_at'])
            ->map(fn ($l) => (int) $l->created_at->format('Y'))->unique()->sort()->values();

        foreach ($annees as $annee) {
            $requete = ActivityLog::whereYear('created_at', $annee)->where('created_at', '<', $limite)->orderBy('id');
            $lignes = (clone $requete)->count();
            $fichier = self::DOSSIER.'/journal-activite-'.$annee.'-archive-du-'.today()->format('Y-m-d').'.csv.gz';
            $bilan[] = ['annee' => $annee, 'lignes' => $lignes, 'fichier' => $fichier];
            if ($simuler || $lignes === 0) {
                continue;
            }

            $csv = fopen('php://temp', 'w+');
            fwrite($csv, "\u{FEFF}");
            fputcsv($csv, ['Identifiant', 'Date', 'Heure', 'Acteur', 'Action', 'Description', 'Élément', 'N° élément', 'Concerne', 'Fédération (n°)', 'Adresse IP', 'Détails'], ';', escape: '');
            $ids = [];
            $requete->chunk(1000, function ($logs) use ($csv, &$ids) {
                foreach ($logs as $log) {
                    fputcsv($csv, [$log->id, $log->created_at->format('d/m/Y'), $log->created_at->format('H:i:s'), $log->causer_name ?? 'Système',
                        $log->action, $log->description, $log->subject_type, $log->subject_id, $log->subject_name, $log->federation_id, $log->ip,
                        $log->details ? json_encode($log->details, JSON_UNESCAPED_UNICODE) : ''], ';', escape: '');
                    $ids[] = $log->id;
                }
            });
            rewind($csv);
            Storage::disk('local')->put($fichier, gzencode(stream_get_contents($csv), 9));
            fclose($csv);

            // Suppression seulement après l'écriture réussie de l'archive.
            if (Storage::disk('local')->exists($fichier)) {
                DB::transaction(fn () => collect($ids)->chunk(1000)->each(fn ($lot) => ActivityLog::whereIn('id', $lot)->delete()));
            }
        }

        return $bilan;
    }

    /** Archives déjà produites (les plus récentes d'abord). */
    public static function archives(): array
    {
        return collect(Storage::disk('local')->files(self::DOSSIER))
            ->map(fn ($f) => ['fichier' => basename($f), 'taille' => Storage::disk('local')->size($f)])
            ->sortByDesc('fichier')->values()->all();
    }
}
