<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Côté DSHN et administration, deux rubriques distinctes dans le menu :
 * « Rapports d'activité » et « Programmes budgétisés » (budgétisé et réaménagé).
 */
class RubriquesDocumentsTest extends TestCase
{
    private User $dshn;

    private User $judo;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
        $this->dshn = User::create(['name' => 'Agent DSHN', 'email' => 'dshn@example.test', 'password' => 'Test-only-password', 'role' => 'dshn', 'status' => 'active']);
        $this->judo = User::create(['name' => 'Judo', 'federation_name' => 'Fédération Burkinabè de Judo', 'email' => 'judo@example.test', 'password' => 'Test-only-password', 'role' => 'federation', 'status' => 'active']);
        Report::create(['user_id' => $this->judo->id, 'type' => 'rapport_activite', 'year' => 2026, 'status' => 'soumis']);
        Report::create(['user_id' => $this->judo->id, 'type' => 'rapport_activite', 'year' => 2025, 'status' => 'valide']);
        Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2027, 'status' => 'soumis']);
        Report::create(['user_id' => $this->judo->id, 'type' => 'programme_reamenage', 'year' => 2027, 'status' => 'soumis']);
        Report::create(['user_id' => $this->judo->id, 'type' => 'programme_budgetise', 'year' => 2026, 'status' => 'brouillon']);
    }

    public function test_le_menu_separe_rapports_et_programmes_avec_leurs_compteurs(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.dashboard'))
            ->assertOk()
            ->assertDontSee('Rapports &amp; programmes', false)
            ->assertSeeInOrder(['Rapports d’activité', '1', 'en attente', 'Programmes budgétisés', '2', 'en attente'])
            ->assertSee(route('dshn.reports.index'), false)
            ->assertSee(route('dshn.programmes.index'), false)
            ->assertSeeInOrder(['Rapports à examiner', 'Programmes à examiner']);

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'Test-only-password', 'role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin)->get(route('admin.programmes.index'))->assertOk()
            ->assertSee(route('admin.reports.index'), false)->assertSee('Programmes budgétisés');
    }

    public function test_la_rubrique_rapports_ne_liste_que_les_rapports_d_activite(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.reports.index', ['statut' => 'tous']))
            ->assertOk()
            ->assertSee('<title>Rapports d’activité', false)
            ->assertSee('Retrouvez les rapports d’activité transmis par les fédérations')
            ->assertViewHas('reports', fn ($reports) => $reports->total() === 2 && $reports->every(fn ($r) => $r->type === 'rapport_activite'))
            ->assertViewHas('counts', fn ($counts) => (int) $counts['total'] === 2 && (int) $counts['soumis'] === 1)
            ->assertDontSee('id="reportType"', false);
    }

    public function test_la_rubrique_programmes_regroupe_budgetise_et_reamenage(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.programmes.index'))
            ->assertOk()
            ->assertSee('<title>Programmes budgétisés', false)
            ->assertViewHas('reports', fn ($reports) => $reports->total() === 2 && $reports->pluck('type')->sort()->values()->all() === ['programme_budgetise', 'programme_reamenage'])
            ->assertSee('id="reportType"', false)
            ->assertSeeInOrder(['Tous les programmes', 'Budgétisés', 'Réaménagés']);

        $this->get(route('dshn.programmes.index', ['type' => 'programme_reamenage']))->assertOk()
            ->assertViewHas('reports', fn ($reports) => $reports->total() === 1 && $reports->first()->type === 'programme_reamenage');
    }

    public function test_un_ancien_lien_par_type_rejoint_la_bonne_rubrique(): void
    {
        $this->actingAs($this->dshn)->get(route('dshn.reports.index', ['type' => 'programme_budgetise', 'annee' => 2027, 'statut' => 'tous']))
            ->assertRedirect(route('dshn.programmes.index', ['type' => 'programme_budgetise', 'annee' => 2027, 'statut' => 'tous']));
        $this->get(route('dshn.programmes.index', ['type' => 'rapport_activite']))
            ->assertRedirect(route('dshn.reports.index', ['type' => 'rapport_activite']));
    }

    public function test_cote_federation_le_menu_separe_aussi_rapports_et_programmes(): void
    {
        $rapports = route('documents.index', ['type' => 'rapport_activite']);
        $programmes = route('documents.index', ['type' => 'programme_budgetise']);

        $this->actingAs($this->judo)->get(route('dashboard'))->assertOk()
            ->assertDontSee('Rapports &amp; programmes', false)
            ->assertSeeInOrder(['Rapports d’activité', 'Programmes budgétisés'])
            ->assertSee('href="'.$rapports.'"', false)
            ->assertSee('href="'.$programmes.'"', false);

        // Rubrique des rapports : pas d'onglets vers les programmes.
        $this->get(route('documents.index', ['type' => 'rapport_activite', 'annee' => 2026]))->assertOk()
            ->assertSee('<title>Rapports d’activité', false)
            ->assertSee('<a class="platform-nav-link active" href="'.$rapports.'"', false)
            ->assertSee('constitué à partir de vos activités validées par la DGF')
            ->assertDontSee('class="doc-tabs"', false);

        // Rubrique des programmes : onglets budgétisé / réaménagé.
        $this->get(route('documents.index', ['type' => 'programme_reamenage', 'annee' => 2027]))->assertOk()
            ->assertSee('<title>Programmes budgétisés', false)
            ->assertSee('<a class="platform-nav-link active" href="'.$programmes.'"', false)
            ->assertSee('class="doc-tabs"', false)
            ->assertSeeInOrder(['Programme budgétisé', 'Programme réaménagé'])
            ->assertDontSee('<span class="doc-tab-title">Rapport', false);

        $reamenage = Report::where('type', 'programme_reamenage')->first();
        $this->get(route('activity-form.show', $reamenage))->assertOk()
            ->assertSee('href="'.e(route('documents.index', ['type' => 'programme_reamenage', 'annee' => 2027])).'">← Programmes budgétisés</a>', false)
            ->assertSee('<a class="platform-nav-link active" href="'.$programmes.'"', false);
    }

    public function test_le_retour_depuis_un_document_mene_a_sa_rubrique(): void
    {
        $rapport = Report::where('type', 'rapport_activite')->where('year', 2026)->first();
        $reamenage = Report::where('type', 'programme_reamenage')->first();

        $this->actingAs($this->dshn)->get(route('activity-form.show', $rapport))->assertOk()
            ->assertSee('href="'.route('dshn.reports.index').'">← Rapports d’activité</a>', false);
        $this->get(route('activity-form.show', $reamenage))->assertOk()
            ->assertSee('href="'.route('dshn.programmes.index').'">← Programmes budgétisés</a>', false)
            ->assertSee('<a class="platform-nav-link active" href="'.route('dshn.programmes.index').'"', false);
    }
}
