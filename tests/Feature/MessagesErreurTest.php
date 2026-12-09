<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Messages d'erreur de toute la plateforme : courts, sans alarme, et qui disent comment corriger. */
class MessagesErreurTest extends TestCase
{
    private function erreur(array $donnees, array $regles, array $libelles = []): string
    {
        return Validator::make($donnees, $regles, [], $libelles)->errors()->first();
    }

    public function test_messages_courts_avec_le_nom_lisible_du_champ(): void
    {
        $this->assertSame('Renseignez « date de début ».', $this->erreur(['date_debut' => ''], ['date_debut' => 'required']));
        $this->assertSame('« montant » : saisissez un nombre (chiffres uniquement).', $this->erreur(['montant' => 'abc'], ['montant' => 'numeric']));
        $this->assertSame('« adresse e-mail » incomplète : elle doit ressembler à nom@exemple.bf.', $this->erreur(['email' => 'judo@'], ['email' => 'email']));
        $this->assertSame('« motif » : 500 caractères au maximum, raccourcissez le texte.', $this->erreur(['motif' => str_repeat('a', 501)], ['motif' => 'max:500']));
        $this->assertSame('« Date de fin » : choisissez une date égale ou postérieure à « Date de début ».',
            $this->erreur(['debut' => '2026-05-02', 'fin' => '2026-05-01'], ['fin' => 'after_or_equal:debut'], ['debut' => 'Date de début', 'fin' => 'Date de fin']));
    }

    public function test_taille_de_fichier_en_mo(): void
    {
        $fichier = UploadedFile::fake()->create('piece.pdf', 6000, 'application/pdf');

        $this->assertSame('« pièce justificative » : fichier trop lourd (5 Mo maximum), réduisez-le.',
            $this->erreur(['piece' => $fichier], ['piece' => 'file|max:5120'], ['piece' => 'pièce justificative']));
        $this->assertSame('« photo » : fichier trop lourd (2 Mo maximum), réduisez-le.',
            $this->erreur(['photo' => $fichier], ['photo' => 'file|max:2048']));
    }

    public function test_date_de_naissance_sans_mot_anglais(): void
    {
        $message = $this->erreur(['date_naissance' => now()->addDay()->toDateString()], ['date_naissance' => 'before:today']);

        $this->assertSame('La date de naissance doit être passée : vérifiez l’année.', $message);
        $this->assertStringNotContainsString('today', $message);
    }

    public function test_les_pages_chargent_la_verification_avant_envoi(): void
    {
        \Tests\Support\UiDatabase::create();
        foreach ([route('login'), route('password.request')] as $page) {
            $this->get($page)->assertOk()->assertSee('js/verification-formulaires.js', false);
        }
        $this->assertStringContainsString('verification-formulaires.js', file_get_contents(resource_path('views/layouts/dashboard.blade.php')));
        $this->assertStringContainsString('verification-formulaires.js', file_get_contents(resource_path('views/suivi/layouts/app.blade.php')));
    }
}
