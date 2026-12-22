<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

/** Règle des mots de passe : 8 caractères minimum, avec au moins une lettre, un chiffre et un caractère spécial. */
class RegleMotDePasseTest extends TestCase
{
    private function accepte(string $motDePasse): bool
    {
        return Validator::make(['password' => $motDePasse], ['password' => [Password::defaults()]])->passes();
    }

    public function test_mots_de_passe_acceptes(): void
    {
        $this->assertTrue($this->accepte('judo2026!'));      // minuscules seulement : accepté
        $this->assertTrue($this->accepte('Azerty@1'));       // mot de passe courant : plus de refus « fuite de données »
    }

    public function test_mots_de_passe_refuses(): void
    {
        $this->assertFalse($this->accepte('ab1!xyz'));       // 7 caractères
        $this->assertFalse($this->accepte('judojudo!'));     // sans chiffre
        $this->assertFalse($this->accepte('judo20266'));     // sans caractère spécial
        $this->assertFalse($this->accepte('20262026!'));     // sans lettre
    }

    public function test_plus_de_verification_des_fuites_meme_en_production(): void
    {
        $this->app['env'] = 'production';

        $this->assertTrue($this->accepte('Password@1'));
    }
}
