<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CanvasAxe;
use App\Models\CanvasSousAxe;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Corrections ciblées : la DSHN renvoie un programme en signalant les lignes à reprendre,
 * la fédération les retrouve surlignées dans son formulaire, puis la DSHN vérifie au
 * nouvel examen ; la validation efface les corrections.
 */
class CorrectionsCibleesTest extends TestCase
{
    private User $federation;

    private User $dshn;

    private int $annee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->annee = now()->year + 1;
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        // Le schéma de test simplifié des documents n'a pas les colonnes de validation.
        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('validated_by')->nullable();
            $table->timestamp('validated_at')->nullable();
        });
        $this->federation = User::create(['name' => 'Boxe', 'federation_name' => 'Fédération Burkinabè de Boxe', 'email' => 'boxe@example.test',
            'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => $this->annee, 'ouvre_le' => today()->subDay(), 'ferme_le' => today()->addMonth()]);
        $axe = CanvasAxe::create(['code' => 'I', 'label' => 'Activités sportives', 'sort_order' => 1]);
        CanvasSousAxe::create(['canvas_axe_id' => $axe->id, 'code' => 'I.1', 'label' => 'Compétitions', 'lignes_count' => 1, 'sort_order' => 1]);
        CanvasSousAxe::create(['canvas_axe_id' => $axe->id, 'code' => 'I.2', 'label' => 'Formation', 'lignes_count' => 1, 'sort_order' => 2]);
    }

    private function programme(): Report
    {
        $programme = Report::create(['user_id' => $this->federation->id, 'type' => 'programme_budgetise', 'year' => $this->annee, 'status' => 'soumis']);
        foreach ([['I.1', 1, 'Championnat national', 900000], ['I.1', 2, 'Coupe du Faso', 500000], ['I.2', 1, 'Stage des jeunes', 300000]] as [$code, $numero, $designation, $montant]) {
            $programme->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => $code, 'sous_axe_label' => $code === 'I.1' ? 'Compétitions' : 'Formation',
                'numero_ligne' => $numero, 'designation' => $designation, 'montant' => $montant]);
        }

        return $programme;
    }

    private function ligne(Report $programme, string $designation): int
    {
        return $programme->budgetLines()->where('designation', $designation)->value('id');
    }

    public function test_la_dshn_renvoie_un_programme_en_signalant_des_lignes(): void
    {
        $programme = $this->programme();
        $coupe = $this->ligne($programme, 'Coupe du Faso');
        $stage = $this->ligne($programme, 'Stage des jeunes');

        $this->actingAs($this->dshn)->get(route('activity-form.show', $programme))->assertOk()
            ->assertSee('name="corrections['.$coupe.'][signalee]"', false)
            ->assertSee('Renvoyer pour correction')
            ->assertSee('Motif général (facultatif si des lignes sont signalées)')
            ->assertSee('js/corrections-document.js', false);

        // Ni motif ni ligne : refusé ; ligne signalée sans correction attendue : refusé.
        $this->post(route('dshn.reports.reject', $programme), [])->assertSessionHasErrors('rejection_reason');
        $this->post(route('dshn.reports.reject', $programme), ['corrections' => [$coupe => ['signalee' => 1]]])
            ->assertSessionHasErrors(['corrections.'.$coupe.'.commentaire' => 'Précisez la correction attendue pour « Coupe du Faso ».']);
        $this->assertSame('soumis', $programme->fresh()->status);

        $this->post(route('dshn.reports.reject', $programme), ['rejection_reason' => '', 'corrections' => [
            $coupe => ['signalee' => 1, 'commentaire' => 'Montant à justifier par un devis.'],
            $stage => ['signalee' => 1, 'commentaire' => 'Préciser la période du stage.'],
            $this->ligne($programme, 'Championnat national') => ['commentaire' => 'Non signalée : ignorée.'],
        ]])->assertSessionHasNoErrors()->assertSessionHas('status', $programme->typeLabel().' ('.$this->annee.') renvoyé à la fédération avec 2 lignes à corriger.');

        $programme->refresh();
        $this->assertSame('rejete', $programme->status);
        $this->assertSame('2 lignes à corriger : voir le détail des lignes signalées.', $programme->rejection_reason);
        $this->assertSame(['I.1|2', 'I.2|1'], $programme->lignesACorriger()->keys()->all());
        $this->assertSame('Montant à justifier par un devis.', $programme->lignesACorriger()['I.1|2']['commentaire']);
        $this->assertSame('Coupe du Faso', $programme->lignesACorriger()['I.1|2']['designation']);

        $log = ActivityLog::where('action', 'rejected')->sole();
        $this->assertStringContainsString('2 lignes à corriger', $log->description);
        $this->assertSame('Montant à justifier par un devis.', $log->details['corrections']['I.1 n° 2 · Coupe du Faso']);
        $avis = $this->federation->fresh()->notifications->first()->data;
        $this->assertStringContainsString('2 lignes signalées.', $avis['message']);
    }

    public function test_la_federation_retrouve_les_lignes_a_corriger_puis_la_dshn_verifie(): void
    {
        $programme = $this->programme();
        $this->actingAs($this->dshn)->post(route('dshn.reports.reject', $programme), ['rejection_reason' => 'Programme à compléter.', 'corrections' => [
            $this->ligne($programme, 'Coupe du Faso') => ['signalee' => 1, 'commentaire' => 'Montant à justifier par un devis.'],
        ]])->assertSessionHasNoErrors();

        // Fédération : la page du document et le formulaire signalent la ligne.
        $this->actingAs($this->federation)->get(route('activity-form.show', $programme))->assertOk()
            ->assertSeeInOrder(['Motif du renvoi', 'Programme à compléter.', '1 ligne à corriger', 'I.1 n° 2 · Coupe du Faso · 500 000 FCFA', 'Montant à justifier par un devis.'])
            ->assertSee('id="ligne-I-1-2"', false)
            ->assertDontSee('name="corrections[', false);
        $formulaire = $this->get(route('programme-budgetise.create', ['annee' => $this->annee]))->assertOk()
            ->assertSeeInOrder(['Corrections demandées par la DSHN', 'Programme à compléter.', '1 ligne signalée', 'href="#ligne-I-1-2"'], false)
            ->assertSee('class="pf-line has-correction" data-line  id="ligne-I-1-2"', false)
            ->assertSee('<strong>À corriger :</strong> Montant à justifier par un devis.', false);

        // Brouillon enregistré : les corrections restent affichées pendant la correction.
        $saisie = ['year' => $this->annee, 'form_loaded' => '1', 'confirm_submission' => '1', 'lignes' => [
            'I.1' => [1 => ['designation' => 'Championnat national', 'montant' => '900000'], 2 => ['designation' => 'Coupe du Faso', 'montant' => '450000', 'observations' => 'Devis joint']],
            'I.2' => [1 => ['designation' => 'Stage des jeunes', 'montant' => '300000']],
        ]];
        $this->post(route('programme-budgetise.store'), $saisie + ['action' => 'draft'])->assertSessionHasNoErrors();
        $this->get(route('programme-budgetise.create', ['annee' => $this->annee]))->assertOk()
            ->assertSee('Programme à compléter.')->assertSee('Montant à justifier par un devis.');
        $this->post(route('programme-budgetise.store'), $saisie + ['action' => 'submit'])->assertSessionHasNoErrors();

        // Nouvel examen : la DSHN voit les corrections demandées au précédent examen.
        $this->actingAs($this->dshn)->get(route('activity-form.show', $programme))->assertOk()
            ->assertSeeInOrder(['Corrections demandées au précédent examen', 'Programme à compléter.', '1 ligne signalée : vérifiez leur correction'])
            ->assertSee('<strong>Correction demandée :</strong> Montant à justifier par un devis.', false);

        // Validation : les corrections sont effacées.
        $this->post(route('dshn.reports.validate', $programme))->assertSessionHasNoErrors();
        $this->assertNull($programme->fresh()->corrections);
        $this->get(route('activity-form.show', $programme))->assertOk()->assertDontSee('Corrections demandées');
    }

    public function test_un_rapport_d_activite_se_renvoie_avec_un_motif_sans_signalement_de_lignes(): void
    {
        $rapport = Report::create(['user_id' => $this->federation->id, 'type' => 'rapport_activite', 'year' => $this->annee - 1, 'status' => 'soumis']);
        $rapport->budgetLines()->create(['axe' => 'I', 'sous_axe_code' => 'I.1', 'sous_axe_label' => 'Compétitions', 'numero_ligne' => 1, 'designation' => 'Championnat', 'montant' => 100000]);

        $this->actingAs($this->dshn)->get(route('activity-form.show', $rapport))->assertOk()
            ->assertSee('Renvoyer pour correction')->assertSee('Motif du renvoi')
            ->assertDontSee('name="corrections[', false);
        $this->post(route('dshn.reports.reject', $rapport), [])->assertSessionHasErrors(['rejection_reason' => 'Indiquez le motif du renvoi.']);
        $this->post(route('dshn.reports.reject', $rapport), ['rejection_reason' => 'Pièces illisibles'])->assertSessionHasNoErrors();
        $this->assertSame([], $rapport->fresh()->lignesACorriger()->all());
    }
}
