<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\CanvasAxe;
use App\Models\CanvasSousAxe;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Formulaire de programme : un sous-axe sans activité reste vide, et le
 * programme réaménagé s'appuie sur la subvention accordée et sur le
 * programme budgétisé de la même année.
 */
class ProgrammeFormTest extends TestCase
{
    protected User $federation;

    /** Année ouverte de droit pour les programmes : N+1. */
    protected int $annee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->annee = now()->year + 1;
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();

        $this->federation = User::create(['name' => 'Président', 'email' => 'fede@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active', 'federation_name' => 'Fédération de test']);
        // Le programme budgétisé ne se saisit que pendant une session de dépôt ouverte.
        \App\Models\SessionDepot::create(['type' => 'programme_budgetise', 'annee' => $this->annee, 'ouvre_le' => today()->subDay(), 'ferme_le' => today()->addMonth()]);
        \App\Models\SessionDepot::create(['type' => 'programme_reamenage', 'annee' => $this->annee, 'ouvre_le' => today()->subDay(), 'ferme_le' => today()->addMonth()]);
        $axe = CanvasAxe::create(['code' => 'I', 'label' => 'Politique Nationale des Sports AXE-1 : Masse', 'sort_order' => 1]);
        CanvasSousAxe::create(['canvas_axe_id' => $axe->id, 'code' => 'I.1', 'label' => 'Compétitions', 'lignes_count' => 1, 'sort_order' => 1]);
    }

    private function budgetise(): Report
    {
        $report = Report::create(['user_id' => $this->federation->id, 'type' => 'programme_budgetise', 'year' => $this->annee, 'status' => 'valide']);
        $report->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions', 'numero_ligne' => 1, 'designation' => 'Championnat national', 'montant' => 900000]);

        return $report;
    }

    public function test_un_sous_axe_sans_activite_ne_propose_pas_de_ligne_vide(): void
    {
        $this->actingAs($this->federation)->get(route('programme-budgetise.create', ['annee' => $this->annee]))
            ->assertOk()
            ->assertSee('Ajouter une activité')
            ->assertDontSee('lignes[I.1][1][designation]', false)
            ->assertDontSee('Subvention accordée');
    }

    public function test_le_reamenage_affiche_la_subvention_et_propose_de_reprendre_le_budgetise(): void
    {
        $this->budgetise();
        $campaign = Campaign::create(['annee_n1' => $this->annee, 'etape' => 11]);
        CampaignAllocation::create(['campaign_id' => $campaign->id, 'user_id' => $this->federation->id, 'montant_final' => 750000]);

        $this->actingAs($this->federation)->get(route('programme-reamenage.create', ['annee' => $this->annee]))
            ->assertOk()
            ->assertSee('Subvention accordée')
            ->assertSee('data-subvention="750000"', false)
            ->assertSee('Reprendre le programme budgétisé')
            ->assertDontSee('Championnat national');
    }

    public function test_la_reprise_pre_remplit_le_reamenage_sans_rien_enregistrer(): void
    {
        $this->budgetise();

        $this->actingAs($this->federation)->get(route('programme-reamenage.create', ['annee' => $this->annee, 'reprendre' => 1]))
            ->assertOk()
            ->assertSee('activités reprises de votre programme budgétisé '.$this->annee, false)
            ->assertSee('value="Championnat national"', false)
            ->assertSee('value="900000"', false)
            ->assertSee('data-unsaved="true"', false);

        $this->assertFalse(Report::where('type', 'programme_reamenage')->exists());
    }

    private function reamenage(string $action, array $montants): \Illuminate\Testing\TestResponse
    {
        $lignes = [];
        foreach ($montants as $i => $montant) {
            $lignes[$i + 1] = ['designation' => 'Activité '.($i + 1), 'montant' => (string) $montant];
        }

        return $this->actingAs($this->federation)->post(route('programme-reamenage.store'),
            ['action' => $action, 'year' => $this->annee, 'form_loaded' => '1', 'confirm_submission' => '1', 'lignes' => ['I.1' => $lignes]]);
    }

    public function test_le_reamenage_reste_dans_la_subvention_accordee(): void
    {
        $campaign = Campaign::create(['annee_n1' => $this->annee, 'etape' => 11]);
        CampaignAllocation::create(['campaign_id' => $campaign->id, 'user_id' => $this->federation->id, 'montant_final' => 750000]);

        // 500 000 + 300 000 = 800 000 > 750 000 : soumission refusée.
        $this->reamenage('submit', [500000, 300000])
            ->assertSessionHasErrors(['lignes' => 'Le programme réaménagé (800 000 FCFA) dépasse la subvention accordée (750 000 FCFA) de 50 000 FCFA : réduisez vos prévisions pour rester dans le montant attribué.']);
        $this->assertFalse(Report::where('type', 'programme_reamenage')->exists());

        // Le brouillon peut dépasser : rien n'est perdu.
        $this->reamenage('draft', [500000, 300000])->assertSessionHasNoErrors();
        $this->assertSame('brouillon', Report::where('type', 'programme_reamenage')->value('status'));

        // Exactement la subvention : soumis.
        $this->reamenage('submit', [500000, 250000])->assertSessionHasNoErrors();
        $this->assertSame('soumis', Report::where('type', 'programme_reamenage')->value('status'));
    }

    public function test_chaque_activite_a_une_periode_prevue(): void
    {
        $lignes = ['I.1' => [1 => ['designation' => 'Championnat national', 'montant' => '100000', 'date' => '2027-04-10', 'date_fin' => '2027-04-12']]];
        $this->actingAs($this->federation)->post(route('programme-budgetise.store'),
            ['action' => 'draft', 'year' => $this->annee, 'form_loaded' => '1', 'lignes' => $lignes])->assertSessionHasNoErrors();
        $ligne = Report::where('type', 'programme_budgetise')->firstOrFail()->budgetLines()->firstOrFail();
        $this->assertSame('10/04/2027 – 12/04/2027', $ligne->periode());

        $this->get(route('programme-budgetise.create', ['annee' => $this->annee]))
            ->assertOk()->assertSee('Fin prévue')->assertSee('value="2027-04-12"', false);

        // La fin ne précède pas le début.
        $lignes['I.1'][1]['date_fin'] = '2027-04-01';
        $this->post(route('programme-budgetise.store'), ['action' => 'draft', 'year' => $this->annee, 'form_loaded' => '1', 'lignes' => $lignes])
            ->assertSessionHasErrors('lignes.I.1.1.date_fin');
    }

    public function test_la_contribution_des_partenaires_est_un_montant(): void
    {
        $lignes = ['I.1' => [1 => ['designation' => 'Championnat national', 'montant' => '1000000', 'contribution_partenaires' => '250 000 FCFA']]];
        $this->actingAs($this->federation)->post(route('programme-budgetise.store'),
            ['action' => 'draft', 'year' => $this->annee, 'form_loaded' => '1', 'lignes' => $lignes])->assertSessionHasNoErrors();
        $ligne = Report::where('type', 'programme_budgetise')->firstOrFail()->budgetLines()->firstOrFail();
        $this->assertSame('250000.00', $ligne->contribution_partenaires);

        // Le formulaire la reprend comme un montant, mis en forme comme le montant de l'activité.
        $this->get(route('programme-budgetise.create', ['annee' => $this->annee]))->assertOk()
            ->assertSee('value="250000" placeholder="Contribution des partenaires en FCFA (facultatif)" inputmode="numeric"', false)
            ->assertSee('data-field="contribution_partenaires" data-money', false);

        // Un texte libre est refusé avec un message clair.
        $lignes['I.1'][1]['contribution_partenaires'] = 'Partenaire à confirmer';
        $this->post(route('programme-budgetise.store'), ['action' => 'draft', 'year' => $this->annee, 'form_loaded' => '1', 'lignes' => $lignes])
            ->assertSessionHasErrors(['lignes.I.1.1.contribution_partenaires' => 'La contribution des partenaires doit être un montant en FCFA, écrit en chiffres.']);
    }

    public function test_la_migration_convertit_les_contributions_existantes(): void
    {
        $migration = require database_path('migrations/2026_12_03_120000_contribution_partenaires_numerique.php');
        $migration->down();
        $report = $this->budgetise();
        // Valeurs saisies avant le changement, en texte libre (insérées sans le modèle, qui attend désormais un montant).
        $ligne = fn (string $contribution, ?string $observations = null) => \Illuminate\Support\Facades\DB::table('budget_lines')->insertGetId(['report_id' => $report->id,
            'axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions', 'numero_ligne' => 1, 'designation' => 'Activité', 'montant' => 2000000,
            'contribution_partenaires' => $contribution, 'observations' => $observations, 'created_at' => now(), 'updated_at' => now()]);
        $lignes = [$ligne('1 500 000'), $ligne('1.500.000 FCFA'), $ligne('750000'), $ligne('UNICEF, à confirmer', 'Prévu en mai')];

        $migration->up();

        $valeurs = \Illuminate\Support\Facades\DB::table('budget_lines')->whereIn('id', $lignes)->orderBy('id')->get(['contribution_partenaires', 'observations']);
        $this->assertSame([1500000.0, 1500000.0, 750000.0, null], $valeurs->map(fn ($v) => $v->contribution_partenaires !== null ? (float) $v->contribution_partenaires : null)->all());
        $this->assertSame('Prévu en mai · Contribution des partenaires : UNICEF, à confirmer', $valeurs[3]->observations);
    }

    public function test_le_reamenage_attend_la_subvention_arretee(): void
    {
        $this->reamenage('submit', [100000])
            ->assertSessionHasErrors(['lignes' => 'La subvention accordée pour '.$this->annee.' n’est pas encore arrêtée : le programme réaménagé pourra être soumis après la validation de la répartition.']);
        $this->assertFalse(Report::where('type', 'programme_reamenage')->exists());
    }
}
