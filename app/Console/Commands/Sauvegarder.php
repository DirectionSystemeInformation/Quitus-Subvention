<?php

namespace App\Console\Commands;

use App\Support\Sauvegarde;
use Illuminate\Console\Command;
use Throwable;

/** Sauvegarde de la nuit : base de données et pièces déposées (voir App\Support\Sauvegarde, docs/sauvegardes.md). */
class Sauvegarder extends Command
{
    protected $signature = 'sauvegarde:lancer';

    protected $description = 'Sauvegarde la base de données et les pièces déposées dans le dossier des sauvegardes';

    public function handle(): int
    {
        try {
            $bilan = Sauvegarde::lancer();
        } catch (Throwable $e) {
            $this->error('Sauvegarde en échec : '.$e->getMessage());
            Sauvegarde::avertirAdministrateurs($e->getMessage());

            return self::FAILURE;
        }

        if ($bilan === null) {
            $this->warn('Une sauvegarde est déjà en cours : rien à faire.');

            return self::SUCCESS;
        }
        $this->info(Sauvegarde::resume($bilan));
        $this->line('Dossier : '.Sauvegarde::dossier());

        return self::SUCCESS;
    }
}
