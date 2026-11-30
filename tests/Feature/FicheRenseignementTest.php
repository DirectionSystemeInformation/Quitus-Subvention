<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FicheRenseignement;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Fiche de renseignement (évaluation annuelle d'exécution) : remplie par la
 * fédération, vérifiée, modifiable et validée par la DSHN.
 */
class FicheRenseignementTest extends TestCase
{
    private User $federation;

    private User $dshn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 30));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        $this->federation = User::create(['name' => 'Fédération Burkinabè de Lutte', 'federation_name' => 'Fédération Burkinabè de Lutte', 'email' => 'lutte@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        $campagne = Campaign::create(['annee_n1' => 2026, 'etape' => 12, 'statut' => 'termine']);
        CampaignAllocation::create(['campaign_id' => $campagne->id, 'user_id' => $this->federation->id, 'montant_final' => 24000000]);
    }

    /** Fiche de la FBL, exemple du modèle DSHN. */
    private function donnees(): array
    {
        return [
            'execution' => ['programmees' => ['nat' => '12', 'inter' => '9'], 'realisees' => ['nat' => '3', 'inter' => '2'],
                'hors_programme' => ['nat' => '3', 'inter' => '6'], 'non_realisees' => ['nat' => '9', 'inter' => '7']],
            'financements' => ['subvention' => '24 000 000', 'fonds_propres' => '5 000 000', 'apport_partenaires' => '5 000 000',
                'nb_partenaires' => '4', 'partenaires' => 'SONABY, SODIBO, ONASER, CNOSB'],
            'performance' => ['competitions' => ['zonales' => '3', 'continentales' => '1'],
                'medailles' => ['zonales' => ['or' => '5', 'argent' => '8', 'bronze' => '4'], 'continentales' => ['or' => '1', 'bronze' => '9']],
                'medailles_genre' => ['zonales' => ['or' => ['g' => '2', 'f' => '3']]]],
            'gouvernance' => ['instances' => ['ben' => '9', 'dtn' => '6', 'conseil_gestion' => '1', 'assemblee_generale' => '2'],
                'formations' => ['hommes' => '30', 'femmes' => '3']],
            'contraintes' => 'Insuffisance de ressources financières.',
            'observations' => 'Forte résilience de la fédération.',
        ];
    }

    public function test_la_federation_remplit_sa_fiche_avec_les_reperes_de_la_plateforme(): void
    {
        $this->actingAs($this->federation)->get(route('fiche.index'))
            ->assertOk()
            ->assertSee('Fiche de renseignement')
            ->assertSee('Non commencée')
            ->assertSeeInOrder(['Exécution des programmes d’activités', 'Financements', 'Performance sportive', 'Gouvernance', 'Contraintes et observations'], false)
            ->assertSee('Subvention accordée sur la plateforme : 24 000 000 FCFA.');

        $this->put(route('fiche.save', 2026), ['intent' => 'draft', 'donnees' => $this->donnees()])->assertSessionHasNoErrors();

        $fiche = FicheRenseignement::sole();
        $this->assertSame('brouillon', $fiche->statut);
        $this->assertSame(24000000, $fiche->valeur('financements.subvention'));
        $this->assertSame(23.8, $fiche->tauxRealisation());          // 5 / 21
        $this->assertEquals(34000000, $fiche->montantTotal());
        $this->assertSame(29.4, $fiche->tauxAutofinancement());      // 10 / 34
        $this->assertSame(27, $fiche->totalMedailles());

        $this->get(route('fiche.index', ['annee' => 2026]))->assertOk()->assertSee('Brouillon')->assertSee('value="24000000"', false);
    }

    public function test_la_soumission_controle_la_coherence_puis_fige_la_fiche(): void
    {
        $donnees = $this->donnees();
        $donnees['execution']['realisees']['nat'] = '15';
        $this->actingAs($this->federation)->put(route('fiche.save', 2026), ['intent' => 'submit', 'donnees' => $donnees])
            ->assertSessionHasErrors('donnees.execution.realisees.nat');
        $this->assertSame(0, FicheRenseignement::count());

        $this->put(route('fiche.save', 2026), ['intent' => 'submit', 'donnees' => $this->donnees()])->assertSessionHasNoErrors();
        $this->assertSame('soumise', FicheRenseignement::sole()->statut);
        $this->assertTrue(ActivityLog::where('description', 'a soumis sa fiche de renseignement 2026')->exists());

        // Soumise : la fédération ne la modifie plus.
        $this->get(route('fiche.index', ['annee' => 2026]))->assertOk()->assertSee('consultation seule')->assertDontSee('Soumettre à la DSHN');
        $this->put(route('fiche.save', 2026), ['intent' => 'draft', 'donnees' => ['contraintes' => 'Autre']])->assertSessionHasErrors('fiche');
        $this->assertSame('Insuffisance de ressources financières.', FicheRenseignement::sole()->valeur('contraintes'));
    }

    public function test_la_dshn_verifie_modifie_demande_une_correction_puis_valide(): void
    {
        $this->actingAs($this->federation)->put(route('fiche.save', 2026), ['intent' => 'submit', 'donnees' => $this->donnees()]);
        $fiche = FicheRenseignement::sole();

        $this->actingAs($this->dshn)->get(route('dshn.fiches.index', ['annee' => 2026]))
            ->assertOk()
            ->assertSeeInOrder(['1', 'À vérifier'])
            ->assertSeeInOrder(['Fédération Burkinabè de Lutte', 'À vérifier', '23,8 %', '34 000 000 FCFA', '29,4 %', '27', 'Vérifier']);

        // La DSHN corrige un chiffre : enregistré à son nom et tracé.
        $donnees = $this->donnees();
        $donnees['gouvernance']['instances']['ben'] = '10';
        $this->get(route('dshn.fiches.show', $fiche))->assertOk()->assertSee('Valider la fiche')->assertSee('value="9"', false);
        $this->put(route('dshn.fiches.update', $fiche), ['donnees' => $donnees])->assertSessionHasNoErrors();
        $fiche->refresh();
        $this->assertSame(10, $fiche->valeur('gouvernance.instances.ben'));
        $this->assertSame($this->dshn->id, $fiche->updated_by);
        $this->assertTrue(ActivityLog::where('description', 'like', 'a modifié la fiche de renseignement 2026%')->exists());

        // Correction demandée : la fédération voit le motif et peut de nouveau modifier.
        $this->post(route('dshn.fiches.correct', $fiche), ['motif' => 'Compléter les médailles par genre'])->assertSessionHasNoErrors();
        $this->assertSame('a_corriger', $fiche->fresh()->statut);
        $this->actingAs($this->federation)->get(route('fiche.index', ['annee' => 2026]))
            ->assertOk()->assertSee('« Compléter les médailles par genre »', false)->assertSee('Soumettre à la DSHN');
        $this->put(route('fiche.save', 2026), ['intent' => 'submit', 'donnees' => $donnees])->assertSessionHasNoErrors();

        $this->actingAs($this->dshn)->post(route('dshn.fiches.validate', $fiche))->assertSessionHasNoErrors();
        $fiche->refresh();
        $this->assertSame('validee', $fiche->statut);
        $this->assertSame($this->dshn->id, $fiche->validated_by);
        $this->actingAs($this->federation)->get(route('fiche.index', ['annee' => 2026]))->assertOk()->assertSee('Validée par la DSHN');
    }

    public function test_acces_et_brouillon(): void
    {
        $this->actingAs($this->federation)->put(route('fiche.save', 2026), ['intent' => 'draft', 'donnees' => $this->donnees()]);
        $fiche = FicheRenseignement::sole();

        // Un brouillon n'est pas encore à valider.
        $this->actingAs($this->dshn)->post(route('dshn.fiches.validate', $fiche))->assertStatus(422);
        $this->get(route('dshn.fiches.index', ['annee' => 2026]))->assertOk()->assertSee('En cours de saisie');

        // Une fédération n'accède pas aux fiches des autres (espace DSHN).
        $this->actingAs($this->federation)->get(route('dshn.fiches.show', $fiche))->assertForbidden();
        // Pas de fiche pour une année future.
        $this->get(route('fiche.index', ['annee' => 2027]))->assertNotFound();
    }

    public function test_le_panneau_de_synthese_et_les_aides_de_saisie(): void
    {
        $this->actingAs($this->federation)->get(route('fiche.index', ['annee' => 2026]))
            ->assertOk()
            ->assertSee('Synthèse 2026')
            ->assertSeeInOrder(['Taux de réalisation', 'Ressources mobilisées', 'Autofinancement', 'Médailles'])
            ->assertSeeInOrder(['href="#fiche-execution"', 'href="#fiche-financements"', 'href="#fiche-performance"', 'href="#fiche-gouvernance"', 'href="#fiche-contraintes"'], false)
            ->assertSee('id="fiche-execution"', false)
            ->assertSee('data-alerte="execution"', false)
            ->assertSee('data-subvention-plateforme="24000000"', false)
            ->assertSee('data-reprendre="financements.subvention" data-valeur="24000000"', false)
            ->assertSee('Mettre 0 dans les cases vides de cette rubrique')
            ->assertSee('placeholder="–"', false)
            ->assertSee('form="ficheForm"', false)
            ->assertDontSee(route('fiche.pdf', 2026), false);   // pas de PDF avant le premier enregistrement
    }

    public function test_le_pdf_reprend_le_modele_dshn(): void
    {
        $this->actingAs($this->federation)->get(route('fiche.pdf', 2026))->assertNotFound();
        $this->put(route('fiche.save', 2026), ['intent' => 'submit', 'donnees' => $this->donnees()]);
        $fiche = FicheRenseignement::sole();

        $this->get(route('fiche.index', ['annee' => 2026]))->assertSee(route('fiche.pdf', 2026), false);
        $this->get(route('fiche.pdf', 2026))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->dshn)->get(route('dshn.fiches.pdf', $fiche))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Contenu du modèle : en-tête, tableaux, valeurs ; « PROVISOIRE » tant que la fiche n'est pas validée.
        $html = view('pdf.fiche-renseignement', ['fiche' => $fiche->fresh('federation')])->render();
        foreach (['DIRECTION DU SPORT DE HAUT NIVEAU', 'Évaluation annuelle d’exécution des programmes d’activités des fédérations', 'Année 2026',
            '1. Exécution des programmes d’activités', '2. Financements', '3. Performance sportive', '4. Gouvernance', 'Contraintes de réalisation :',
            '24 000 000', '34 000 000', '23,8 %', '29,4 %', 'T = 27 médailles', 'Formations / stages = 33', 'PROVISOIRE'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }
        $fiche->update(['statut' => 'validee', 'validated_at' => now()]);
        $this->assertStringNotContainsString('PROVISOIRE', view('pdf.fiche-renseignement', ['fiche' => $fiche->fresh('federation')])->render());

        // Une autre fédération n'obtient pas ce PDF.
        $autre = User::create(['name' => 'Fédération Burkinabè de Judo', 'federation_name' => 'Fédération Burkinabè de Judo', 'email' => 'judo@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        $this->actingAs($autre)->get(route('fiche.pdf', 2026))->assertNotFound();
        $this->get(route('dshn.fiches.pdf', $fiche))->assertForbidden();
    }
}
