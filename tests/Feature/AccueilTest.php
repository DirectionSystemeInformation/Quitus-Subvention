<?php

namespace Tests\Feature;

use App\Models\Parametre;
use App\Models\SessionDepot;
use App\Support\CalendrierDepot;
use App\Support\Delais;
use Illuminate\Support\Facades\URL;
use Tests\Support\UiDatabase;
use Tests\TestCase;

/**
 * Page d'accueil : calendrier de dépôt tiré de « Délais et sessions », seconde plateforme
 * ouverte par le même compte, acteurs de chaque étape du parcours.
 */
class AccueilTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(9, 0));
        URL::forceRootUrl('http://localhost');
        UiDatabase::create();
    }

    private function carte(string $titre): array
    {
        return collect(CalendrierDepot::accueil())->first(fn ($c) => str_starts_with($c['titre'], $titre));
    }

    public function test_sans_session_les_dates_restent_a_annoncer(): void
    {
        $this->assertSame(['À annoncer', 'Dates fixées prochainement par la DSHN'], [$this->carte('Programme budgétisé')['puce'], $this->carte('Programme budgétisé')['texte']]);
        $this->assertSame('30 jours après la fin de chaque activité', $this->carte('Pièces justificatives')['texte']);
    }

    public function test_une_session_ouverte_a_venir_ou_close(): void
    {
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-12-01', 'ferme_le' => '2026-12-31']);
        SessionDepot::create(['type' => 'programme_reamenage', 'annee' => 2027, 'ouvre_le' => '2027-01-05', 'ferme_le' => '2027-01-20']);
        Parametre::definir(Delais::JUSTIFICATION_JOURS, '45');

        $budgetise = $this->carte('Programme budgétisé');
        $this->assertSame(['Programme budgétisé 2027', 'ouvert', 'Jusqu’au 31 décembre 2026', '29 jours restants', 3],
            [$budgetise['titre'], $budgetise['etat'], $budgetise['texte'], $budgetise['detail'], $budgetise['progression']]);
        $reamenage = $this->carte('Programme réaménagé');
        $this->assertSame(['a-venir', 'Ouvre le 5 janvier 2027', 'Jusqu’au 20 janvier 2027'], [$reamenage['etat'], $reamenage['texte'], $reamenage['detail']]);
        $this->assertSame('45 jours après la fin de chaque activité', $this->carte('Pièces justificatives')['texte']);

        // Dernier jour, puis session close.
        $this->travelTo(now()->setDate(2026, 12, 31));
        $this->assertSame('Dernier jour aujourd’hui', $this->carte('Programme budgétisé')['detail']);
        $this->travelTo(now()->setDate(2027, 1, 2));
        $this->assertSame(['ferme', 'Clos depuis le 31 décembre 2026'], [$this->carte('Programme budgétisé')['etat'], $this->carte('Programme budgétisé')['texte']]);
        $this->assertSame('1er décembre 2026', CalendrierDepot::date(\Illuminate\Support\Carbon::parse('2026-12-01')));
    }

    public function test_la_page_d_accueil_presente_le_calendrier_les_deux_plateformes_et_les_acteurs(): void
    {
        SessionDepot::create(['type' => 'programme_budgetise', 'annee' => 2027, 'ouvre_le' => '2026-12-01', 'ferme_le' => '2026-12-31']);

        $this->get(route('home'))->assertOk()
            ->assertSeeInOrder(['Calendrier de dépôt', 'au 2 décembre 2026', 'Programme budgétisé 2027', 'Ouvert', 'Jusqu’au 31 décembre 2026', '29 jours restants',
                'Programme réaménagé', 'À annoncer', 'Pièces justificatives', '30 jours après la fin de chaque activité'])
            ->assertSee('Suivi des talents sportifs')
            ->assertSeeInOrder(['Suivez l\'instruction et l\'arbitrage', 'DSHN', 'DG', 'Comité d’arbitrage', 'Ministre'], false)
            ->assertSee('ce que fait le Ministère');
    }
}
