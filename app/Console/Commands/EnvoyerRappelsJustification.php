<?php

namespace App\Console\Commands;

use App\Models\FederationActivity;
use App\Notifications\RappelJustification;
use App\Support\DelaiJustification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Rappels du délai de soumission des pièces justificatives (lancée chaque matin par le planificateur) :
 * un e-mail à 7 jours de l'échéance, un autre la veille, regroupés par fédération.
 * Chaque rappel n'est envoyé qu'une fois par activité (rappel_j7_at / rappel_j1_at).
 */
class EnvoyerRappelsJustification extends Command
{
    protected $signature = 'rappels:justification {--simuler : Affiche les rappels sans envoyer d\'e-mail}';

    protected $description = 'Envoie aux fédérations les rappels avant l\'échéance du délai de justification';

    public function handle(): int
    {
        $aRappeler = FederationActivity::with('user')->withCount('documents')
            ->whereIn('status', ['brouillon', 'rejete', 'soumis'])
            ->where(fn ($q) => $q->whereNull('rappel_j7_at')->orWhereNull('rappel_j1_at'))
            ->get()
            ->map(function (FederationActivity $activite) {
                $delai = DelaiJustification::etat($activite);
                if ($delai['etat'] !== 'proche') {
                    return null; // justifiée, hors délai ou échéance encore lointaine
                }
                $rappel = match (true) {
                    $delai['jours'] <= 1 && $activite->rappel_j1_at === null => 'j1',
                    $delai['jours'] > 1 && $activite->rappel_j7_at === null => 'j7',
                    default => null,
                };

                return $rappel ? ['activite' => $activite, 'rappel' => $rappel] : null;
            })
            ->filter(fn ($r) => $r && $r['activite']->user && $r['activite']->user->status === 'active');

        if ($aRappeler->isEmpty()) {
            $this->info('Aucun rappel à envoyer aujourd\'hui.');

            return self::SUCCESS;
        }

        $envoyes = 0;
        foreach ($aRappeler->groupBy(fn ($r) => $r['activite']->user_id) as $rappels) {
            $federation = $rappels->first()['activite']->user;
            $activites = $rappels->pluck('activite');
            $this->line(sprintf('%s <%s> : %s', $federation->federation_name ?: $federation->name, $federation->email,
                $activites->map(fn ($a) => $a->designation.' (échéance '.DelaiJustification::echeance($a)->format('d/m/Y').')')->implode(', ')));

            if ($this->option('simuler')) {
                continue;
            }

            try {
                $federation->notify(new RappelJustification($activites));
            } catch (\Throwable $e) {
                // Une adresse en échec ne bloque pas les autres fédérations ; le rappel sera retenté demain.
                Log::warning('Rappel de justification non envoyé', ['user_id' => $federation->id, 'erreur' => $e->getMessage()]);
                $this->error('  échec de l\'envoi : '.$e->getMessage());

                continue;
            }

            foreach ($rappels as $r) {
                // Le rappel de la veille rend inutile celui de J-7 s'il n'était pas encore parti.
                $r['activite']->forceFill($r['rappel'] === 'j1'
                    ? ['rappel_j1_at' => now(), 'rappel_j7_at' => $r['activite']->rappel_j7_at ?? now()]
                    : ['rappel_j7_at' => now()])->saveQuietly();
            }
            $envoyes++;
        }

        $this->info($this->option('simuler')
            ? 'Simulation : aucun e-mail envoyé.'
            : $envoyes.' fédération(s) notifiée(s).');

        return self::SUCCESS;
    }
}
