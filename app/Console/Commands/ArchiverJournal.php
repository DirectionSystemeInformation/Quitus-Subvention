<?php

namespace App\Console\Commands;

use App\Support\ConservationJournal;
use Illuminate\Console\Command;

/** Archivage du journal d'activité au-delà de la durée de conservation (planifié chaque mois). */
class ArchiverJournal extends Command
{
    protected $signature = 'journal:archiver {--simuler : Affiche ce qui serait archivé sans rien modifier}';

    protected $description = 'Archive dans un fichier compressé, puis retire de la base, le journal d\'activité plus ancien que la durée de conservation';

    public function handle(): int
    {
        $this->info('Conservation : '.ConservationJournal::annees().' an(s) ; lignes antérieures au '.ConservationJournal::limite()->format('d/m/Y').' archivées.');
        $bilan = ConservationJournal::archiver((bool) $this->option('simuler'));

        if (! $bilan) {
            $this->info('Rien à archiver.');

            return self::SUCCESS;
        }
        foreach ($bilan as $ligne) {
            $this->line(sprintf('%d : %d ligne(s) -> storage/app/private/%s', $ligne['annee'], $ligne['lignes'], $ligne['fichier']));
        }
        $this->info($this->option('simuler') ? 'Simulation : rien n\'a été modifié.' : 'Archivage terminé.');

        return self::SUCCESS;
    }
}
