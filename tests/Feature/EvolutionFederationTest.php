<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\User;
use App\Support\DossierCampagne;
use App\Support\EvolutionFederation;
use App\Support\PonderationGrille;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Évolution d'une fédération sur les 4 dernières campagnes : arbitrage (colonnes et panneau),
 * pondération, fiche de la fédération, statistiques, dossier PDF ; sans score pour la fédération.
 */
class EvolutionFederationTest extends TestCase
{
    private User $boxe;

    private Campaign $courante;

    private CampaignAllocation $allocation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(10, 0));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        (require database_path('migrations/2026_09_17_100000_create_ponderation_tables.php'))->up();
        if (! Schema::hasColumn('campaigns', 'grille_ponderation')) {
            (require database_path('migrations/2026_09_17_100001_add_grille_ponderation_to_campaigns_table.php'))->up();
        }
        (require database_path('migrations/2026_12_02_100000_add_propositions_ponderation.php'))->up();
        Schema::table('federation_activities', function (Blueprint $table) {
            foreach (['date_debut' => 'date', 'date_fin' => 'date', 'submitted_at' => 'timestamp', 'first_submitted_at' => 'timestamp'] as $colonne => $type) {
                if (! Schema::hasColumn('federation_activities', $colonne)) {
                    $table->{$type}($colonne)->nullable();
                }
            }
        });

        $federation = fn (string $nom) => User::create(['name' => $nom, 'federation_name' => 'Fédération Burkinabè de '.$nom, 'email' => uniqid().'@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        $this->boxe = $federation('Boxe');
        $judo = $federation('Judo');
        $lutte = $federation('Lutte');

        // 2023 (hors des 4 dernières), 2024 à 2026 terminées, 2027 en arbitrage.
        $donnees = [
            2023 => [40, 'C2', 12000000, 11000000],
            2024 => [48, 'C1', 14000000, 13000000],
            2025 => [55, 'B3', 16500000, 16000000],
            2026 => [61, 'B1', 19000000, 18500000],
            2027 => [64, 'B1', 21000000, null],
        ];
        foreach ($donnees as $annee => [$score, $categorie, $propose, $final]) {
            $campagne = Campaign::create(['annee_n1' => $annee, 'etape' => $annee === 2027 ? 8 : 12, 'statut' => $annee === 2027 ? 'en_cours' : 'termine']);
            $allocation = CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->boxe->id, 'score_total' => $score, 'categorie' => $categorie[0],
                'categorie_ajustee' => $categorie, 'montant_propose' => $propose, 'montant_arbitre' => $final, 'montant_final' => $final,
                'quitus_delivered_at' => $final ? "$annee-04-10" : null, 'delai_justification_jours' => 30]);
            CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $judo->id, 'score_total' => $score + 10, 'categorie_ajustee' => 'A3', 'montant_final' => $final ? $final + 5000000 : null]);
            CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $lutte->id, 'score_total' => $score - 20, 'categorie_ajustee' => 'D1']);
            if ($annee === 2027) {
                [$this->courante, $this->allocation] = [$campagne, $allocation];
            }
        }

        // Exercice 2026 : fiche validée (71,4 %) et 2 justifications, dont une hors délai.
        FicheRenseignement::create(['user_id' => $this->boxe->id, 'annee' => 2026, 'statut' => 'validee', 'donnees' => [
            'execution' => ['programmees' => ['nat' => 12, 'inter' => 9], 'realisees' => ['nat' => 9, 'inter' => 6]]]]);
        foreach (['2026-03-20 09:00:00', '2026-05-20 09:00:00'] as $transmission) {
            FederationActivity::create(['user_id' => $this->boxe->id, 'year' => 2026, 'status' => 'valide', 'designation' => 'Stage', 'montant' => 100000,
                'date_debut' => '2026-03-01', 'date_fin' => '2026-03-05', 'first_submitted_at' => $transmission, 'submitted_at' => $transmission]);
        }
    }

    private function agent(string $role): User
    {
        return User::create(['name' => 'Agent '.$role, 'email' => $role.'@example.test', 'password' => 'Test-only-password', 'role' => $role, 'status' => 'active']);
    }

    public function test_l_evolution_couvre_les_quatre_dernieres_campagnes_avec_une_synthese(): void
    {
        $evolution = EvolutionFederation::pour($this->boxe, 2027);
        $lignes = $evolution['lignes']->keyBy('annee');

        $this->assertSame([2024, 2025, 2026, 2027], $lignes->keys()->all());
        $this->assertSame([61.0, 'B1', 2, 3, 18500000.0, 71.4, 50.0], [$lignes[2026]['score'], $lignes[2026]['categorie'], $lignes[2026]['rang'], $lignes[2026]['effectif'],
            $lignes[2026]['final'], $lignes[2026]['realisation'], $lignes[2026]['delai']]);
        $this->assertTrue($lignes[2027]['en_cours']);
        $this->assertNull($lignes[2027]['final']);
        $this->assertSame('En progression. Score passé de 48 à 64 points en trois ans (catégorie C1 → B1), subvention finale de 13,0 M à 18,5 M FCFA (+42 %). '
            .'Justifications transmises dans le délai : 50 % en 2026.', $evolution['synthese']);

        // Vue de la fédération : pas de score dans la synthèse.
        $this->assertSame('En progression. Subvention finale de 13,0 M à 18,5 M FCFA (+42 %). Justifications transmises dans le délai : 50 % en 2026.',
            EvolutionFederation::pour($this->boxe, 2027, avecScore: false)['synthese']);
    }

    public function test_l_arbitrage_compare_a_la_campagne_precedente_et_ouvre_l_historique(): void
    {
        $comite = $this->agent('comite_arbitrage');
        $url = route('campagnes.evolution', [$this->courante, $this->allocation]);

        $this->actingAs($comite)->get(route('campagnes.show', $this->courante))->assertOk()
            ->assertSeeInOrder(['Score 2027', 'Subvention 2026', 'Montant proposé', 'Montant arbitré'])
            ->assertSeeInOrder(['Fédération Burkinabè de Boxe', 'B1', '64', '↑ +3', '61 en 2026', '18,5 M FCFA', 'montant final'], false)
            ->assertSee('href="'.$url.'" class="btn btn-sm evolution-btn" data-evolution', false)
            ->assertSee('name="montants['.$this->allocation->id.']" class="form-input js-money-input" autocomplete="off"', false)
            ->assertSee('value="21000000"', false)
            ->assertSee('id="evolutionDialog"', false)
            ->assertSee('js/evolution.js', false);

        // Panneau chargé à la demande, ou page complète sans JavaScript.
        $panneau = $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertStringNotContainsString('<html', $panneau->getContent());
        $panneau->assertSee('Évolution sur 4 campagnes')->assertSee('En progression.')->assertSee('2ᵉ / 3', false)->assertSee('Dossier complet 2027 (PDF)');
        $this->get($url)->assertOk()->assertSee('<html', false)->assertSee('Historique · campagne 2027');

        // Fédération : refusé ; fédération d'une autre campagne : introuvable.
        $this->actingAs($this->boxe)->get($url)->assertForbidden();
        $autre = Campaign::where('annee_n1', 2026)->first();
        $this->actingAs($comite)->get(route('campagnes.evolution', [$autre, $this->allocation]))->assertNotFound();
    }

    public function test_la_federation_voit_son_historique_sans_score_ni_rang(): void
    {
        $this->actingAs($this->boxe)->get(route('statistiques.federation', ['annee' => 2026]))->assertOk()
            ->assertSee('Mes dernières campagnes')
            ->assertSee('Subvention finale (FCFA)')
            ->assertSee('71 %')
            ->assertDontSee('Score de pondération')
            ->assertDontSee('2ᵉ / 3', false)
            ->assertDontSee('Score passé de');
    }

    public function test_l_historique_figure_a_la_ponderation_sur_la_fiche_et_dans_les_statistiques(): void
    {
        $dshn = $this->agent('dshn');
        $this->actingAs($dshn)->get(route('dshn.federations.show', $this->boxe))->assertOk()
            ->assertSee('Évolution sur les dernières campagnes')->assertSee('Score passé de 48 à 64 points');
        $this->actingAs($this->agent('comite_arbitrage'))->get(route('statistiques.nationales', ['annee' => 2027, 'federation' => $this->boxe->id]))->assertOk()
            ->assertSee('Évolution de la Fédération Burkinabè de Boxe');

        $this->courante->update(['etape' => 4, 'grille_ponderation' => PonderationGrille::current()->toSnapshot()]);
        $this->actingAs($dshn)->get(route('campagnes.ponderation.federation', [$this->courante, $this->allocation]))->assertOk()
            ->assertSee('id="dossier-historique-onglet"', false)
            ->assertSee('Évolution sur les dernières campagnes');

        $html = view('pdf.dossier-federation', DossierCampagne::donnees($this->courante, $this->allocation))->render();
        $this->assertStringContainsString('7. Évolution sur les dernières campagnes', $html);
        $this->assertStringContainsString('B1 · 2 / 3', $html);
    }
}
