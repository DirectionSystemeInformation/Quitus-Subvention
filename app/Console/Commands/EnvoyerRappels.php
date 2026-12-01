<?php

namespace App\Console\Commands;

use App\Support\Rappels;
use Illuminate\Console\Command;

/** Rappels du matin : délais de justification et sessions de dépôt (voir App\Support\Rappels). */
class EnvoyerRappels extends Command
{
    protected $signature = 'avis:rappels {--simuler : Compte les rappels à envoyer sans rien envoyer}';

    protected $description = 'Envoie les rappels de délais de justification et de sessions de dépôt';

    public function handle(): int
    {
        $envoyes = Rappels::envoyer((bool) $this->option('simuler'));

        $this->info(($this->option('simuler') ? 'Simulation : ' : '')
            .$envoyes['justification'].' rappel(s) de justification, '.$envoyes['session'].' rappel(s) de session.');

        return self::SUCCESS;
    }
}
