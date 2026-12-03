<?php

namespace Tests\Support;

use App\Models\ActivityLog;
use App\Models\BudgetLine;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

/**
 * Jeu de données des statistiques de pilotage, au 3 décembre 2026 : campagnes 2025 et 2026 terminées,
 * campagne 2027 en pondération, quatre fédérations actives (Boxe, Judo, Lutte, Natation) et une en attente ;
 * programmes, justifications, fiches de renseignement, renvois et sessions de dépôt.
 */
trait ScenarioPilotage
{
    /** @var array<string, User> */
    protected array $f = [];

    /** @var array<int, Campaign> */
    protected array $c = [];

    protected User $dshn;

    /** Situation au 3 décembre 2026 (voir la classe de test qui l'utilise). */
    protected function preparerScenario(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 3)->setTime(10, 0));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_17_100000_create_ponderation_tables.php'))->up();
        if (! Schema::hasColumn('campaigns', 'grille_ponderation')) {
            (require database_path('migrations/2026_09_17_100001_add_grille_ponderation_to_campaigns_table.php'))->up();
        }
        Schema::table('federation_activities', function (Blueprint $table) {
            foreach (['date_debut' => 'date', 'date_fin' => 'date', 'submitted_at' => 'timestamp', 'first_submitted_at' => 'timestamp'] as $colonne => $type) {
                if (! Schema::hasColumn('federation_activities', $colonne)) {
                    $table->{$type}($colonne)->nullable();
                }
            }
        });

        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        foreach (['Boxe', 'Judo', 'Lutte', 'Natation'] as $nom) {
            $this->f[$nom] = User::create(['name' => $nom, 'federation_name' => 'Fédération Burkinabè de '.$nom, 'email' => mb_strtolower($nom).'@example.test',
                'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        }
        // Compte en attente de validation : jamais signalé.
        User::create(['name' => 'Rugby', 'federation_name' => 'Fédération Burkinabè de Rugby', 'email' => 'rugby@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'pending']);

        $this->c[2025] = Campaign::create(['annee_n1' => 2025, 'etape' => 12, 'statut' => 'termine']);
        $this->c[2026] = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'termine', 'ministre_decision' => 'valide', 'ministre_decided_at' => '2026-02-03 11:00:00']);
        $this->c[2027] = Campaign::create(['annee_n1' => 2027, 'etape' => 4, 'statut' => 'en_cours']);

        $allouer = fn (int $annee, string $nom, float $score, ?string $categorie, ?float $propose, ?float $arbitre, ?float $final, ?string $quitus) => CampaignAllocation::create([
            'campaign_id' => $this->c[$annee]->id, 'user_id' => $this->f[$nom]->id, 'score_total' => $score, 'categorie' => $categorie ? $categorie[0] : null, 'categorie_ajustee' => $categorie,
            'montant_propose' => $propose, 'montant_arbitre' => $arbitre, 'montant_final' => $final, 'quitus_delivered_at' => $quitus, 'delai_justification_jours' => $quitus ? 30 : null]);
        $allouer(2025, 'Boxe', 55, 'B2', 17e6, 16e6, 16e6, '2025-04-10');
        $allouer(2025, 'Judo', 66, 'A3', 19e6, 18e6, 18e6, '2025-04-10');
        $allouer(2025, 'Lutte', 42, 'C2', 8e6, 7e6, 7e6, '2025-04-10');
        $allouer(2025, 'Natation', 38, 'C3', null, null, null, null);
        $allouer(2026, 'Boxe', 61, 'B1', 19e6, 18.5e6, 18.5e6, '2026-04-10');
        $allouer(2026, 'Judo', 70, 'A3', 22e6, 21e6, 20e6, '2026-04-12');
        $allouer(2026, 'Lutte', 40, 'C2', 9e6, 8e6, 8e6, '2026-04-15');
        $allouer(2026, 'Natation', 30, 'D1', 7e6, 6.5e6, 6.5e6, '2026-04-15');
        foreach (['Boxe', 'Judo', 'Lutte', 'Natation'] as $nom) {
            $allouer(2027, $nom, 0, null, null, null, null, null);
        }

        // Programmes budgétisés 2026 : demandé = montant moins la contribution des partenaires saisie en chiffres.
        $this->programme('Boxe', 'programme_budgetise', 2026, 'valide', [['Championnat national', 30e6, '5000000'], ['Stage', 10e6, 'Partenaire à confirmer']]);
        $this->programme('Judo', 'programme_budgetise', 2026, 'valide', [['Open international', 40e6, null]]);
        $this->programme('Lutte', 'programme_budgetise', 2026, 'valide', [['Coupe nationale', 16e6, null]]);
        $this->programme('Natation', 'programme_budgetise', 2026, 'valide', [['Championnat', 9e6, null]]);

        // Programme réaménagé 2026 de la Lutte : une activité en retard, une transmise hors délai, une échéance proche, un emplacement vide.
        $reamenage = $this->programme('Lutte', 'programme_reamenage', 2026, 'valide', [
            ['Championnat national', 2e6, null, '2026-03-01', '2026-03-05'],
            ['Stage régional', 3e6, null, '2026-06-08', '2026-06-10'],
            ['Tournoi de fin d’année', 1e6, null, '2026-11-08', '2026-11-10'],
            [null, 0, null],
        ]);
        $this->activite('Lutte', 2026, 3e6, '2026-08-01 09:00', '2026-08-04 09:00', $reamenage->budgetLines[1]->id, '2026-06-10');
        $this->activite('Boxe', 2026, 15e6, '2026-05-01 09:00', '2026-05-07 09:00');
        $this->activite('Judo', 2026, 18e6, '2026-06-01 09:00', '2026-06-05 09:00');
        $this->activite('Natation', 2026, 6e6);
        $this->activite('Boxe', 2025, 14e6, '2025-05-01 09:00', '2025-05-10 09:00');
        $this->activite('Judo', 2025, 15e6);
        $this->activite('Lutte', 2025, 3e6);

        // Fiches de renseignement : médailles (et par genre) et financements.
        $this->fiche('Boxe', 2026, ['zonales' => ['or' => [10, 4, 6]], 'continentales' => ['argent' => [5, 2, 3]], 'internationales' => ['bronze' => [2, 1, 1]]], [18.5e6, 2e6, 3e6]);
        $this->fiche('Judo', 2026, ['zonales' => ['or' => [20, 8, 12]], 'mondiales' => ['bronze' => [1, 1, 0]]], [20e6, 1e6, 4e6]);
        $this->fiche('Lutte', 2026, [], [8e6, 0.5e6, 0]);
        $this->fiche('Boxe', 2025, ['zonales' => ['or' => [8, 0, 0]]], [16e6, 1e6, 1e6]);

        // Renvois : programme budgétisé 2027 du Judo renvoyé deux fois (à corriger), justification de la Natation renvoyée deux fois ;
        // le programme réaménagé 2026 de la Boxe, renvoyé trois fois puis validé, ne compte plus.
        $judo2027 = $this->programme('Judo', 'programme_budgetise', 2027, 'rejete');
        $this->programme('Natation', 'programme_budgetise', 2027, 'soumis');
        $boxe2026 = $this->programme('Boxe', 'programme_reamenage', 2026, 'valide');
        $coupe = FederationActivity::create(['user_id' => $this->f['Natation']->id, 'year' => 2026, 'status' => 'rejete', 'designation' => 'Coupe nationale', 'montant' => 500000]);
        foreach ([['document', $judo2027->id, 2], ['activite', $coupe->id, 2], ['document', $boxe2026->id, 3]] as [$type, $id, $fois]) {
            for ($i = 0; $i < $fois; $i++) {
                ActivityLog::create(['action' => 'rejected', 'description' => 'a rejeté', 'subject_type' => $type, 'subject_id' => $id]);
            }
        }

        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2026, 'ouvre_le' => '2025-12-01', 'ferme_le' => '2025-12-31']);
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-11-20', 'ferme_le' => '2026-12-15']);
    }

    protected function programme(string $nom, string $type, int $annee, string $statut, array $lignes = []): Report
    {
        $report = Report::create(['user_id' => $this->f[$nom]->id, 'type' => $type, 'year' => $annee, 'status' => $statut]);
        foreach ($lignes as $i => $l) {
            BudgetLine::create(['report_id' => $report->id, 'axe' => $l[5] ?? '1', 'axe_label' => $l[8] ?? null, 'sous_axe_code' => $l[6] ?? '1.1', 'sous_axe_label' => $l[7] ?? 'Compétitions',
                'numero_ligne' => $i + 1, 'designation' => $l[0], 'montant' => $l[1], 'contribution_partenaires' => $l[2], 'date' => $l[3] ?? null, 'date_fin' => $l[4] ?? null]);
        }

        return $report->load('budgetLines');
    }

    protected function activite(string $nom, int $annee, float $montant, ?string $transmise = null, ?string $validee = null, ?int $ligne = null, ?string $fin = null): void
    {
        FederationActivity::create(['user_id' => $this->f[$nom]->id, 'year' => $annee, 'status' => 'valide', 'designation' => 'Activité', 'montant' => $montant,
            'submitted_at' => $transmise, 'first_submitted_at' => $transmise, 'validated_at' => $validee, 'programme_line_id' => $ligne, 'date_fin' => $fin]);
    }

    /** $medailles : [niveau => [métal => [total, filles, garçons]]] ; $financements : [subvention, fonds propres, partenaires]. */
    protected function fiche(string $nom, int $annee, array $medailles, array $financements): void
    {
        $performance = ['medailles' => [], 'medailles_genre' => []];
        foreach ($medailles as $niveau => $metaux) {
            foreach ($metaux as $metal => [$total, $f, $g]) {
                $performance['medailles'][$niveau][$metal] = $total;
                $performance['medailles_genre'][$niveau][$metal] = ['f' => $f, 'g' => $g];
            }
        }
        FicheRenseignement::create(['user_id' => $this->f[$nom]->id, 'annee' => $annee, 'statut' => 'validee', 'donnees' => ['performance' => $performance,
            'financements' => ['subvention' => $financements[0], 'fonds_propres' => $financements[1], 'apport_partenaires' => $financements[2]]]]);
    }

    protected function agent(string $role): User
    {
        return User::create(['name' => 'Agent '.$role, 'email' => $role.'@example.test', 'password' => 'Test-only-password', 'role' => $role, 'status' => 'active']);
    }
}
