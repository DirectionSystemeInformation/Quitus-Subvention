<?php

namespace App\Support;

use Barryvdh\DomPDF\PDF;
use Illuminate\Support\Str;
use Normalizer;

/**
 * Tous les PDF de la plateforme passent par cette classe (Pdf::loadView, Pdf::loadHTML : voir AppServiceProvider).
 *
 * Les polices standard des PDF (Helvetica, Times) ne connaissent que le jeu de caractères Windows-1252 :
 * un caractère hors de ce jeu (flèche, signe moins typographique, ≥, espace fine…) s'imprimait « ? ».
 * Il est remplacé par un équivalent lisible ; les accents décomposés (texte copié depuis un Mac ou un PDF)
 * sont recomposés. Les documents composés en DejaVu, police complète, ne sont pas modifiés.
 */
class DocumentPdf extends PDF
{
    /** Caractères de Windows-1252 hors ASCII et Latin-1 (€, guillemets, tirets, œ…). */
    private const WINDOWS_1252 = '\x{20AC}\x{201A}\x{0192}\x{201E}\x{2026}\x{2020}\x{2021}\x{02C6}\x{2030}\x{0160}\x{2039}\x{0152}'
        .'\x{017D}\x{2018}\x{2019}\x{201C}\x{201D}\x{2022}\x{2013}\x{2014}\x{02DC}\x{2122}\x{0161}\x{203A}\x{0153}\x{017E}\x{0178}';

    private const EQUIVALENTS = [
        "\u{2212}" => '-', "\u{2010}" => '-', "\u{2011}" => '-', "\u{2012}" => '-', "\u{2043}" => '-', "\u{2015}" => '—',
        "\u{2192}" => '->', "\u{2190}" => '<-', "\u{2194}" => '<->', "\u{21D2}" => '=>', "\u{27A1}" => '->', "\u{2794}" => '->',
        "\u{2191}" => '+', "\u{2193}" => '-', "\u{2197}" => '+', "\u{2198}" => '-',
        "\u{2265}" => '>=', "\u{2264}" => '<=', "\u{2260}" => '<>', "\u{2248}" => '~',
        "\u{202F}" => "\u{00A0}", "\u{2007}" => "\u{00A0}", "\u{2009}" => ' ', "\u{200A}" => ' ', "\u{2002}" => ' ', "\u{2003}" => ' ',
        "\u{200B}" => '', "\u{200C}" => '', "\u{200D}" => '', "\u{2060}" => '', "\u{FEFF}" => '',
        "\u{2032}" => "'", "\u{2033}" => '"', "\u{2044}" => '/', "\u{2215}" => '/', "\u{2116}" => 'N°',
        "\u{25CF}" => '•', "\u{25E6}" => '•', "\u{2023}" => '•', "\u{25AA}" => '•',
    ];

    public function loadHTML(string $string, ?string $encoding = null): self
    {
        parent::loadHTML(self::caracteresLisibles($string), $encoding);

        return $this;
    }

    public static function caracteresLisibles(string $html): string
    {
        if (class_exists(Normalizer::class)) {
            $html = Normalizer::normalize($html, Normalizer::FORM_C) ?: $html;
        }
        if (str_contains($html, 'DejaVu')) {
            return $html;
        }

        return preg_replace_callback('/[^\x{00}-\x{7F}\x{A0}-\x{FF}'.self::WINDOWS_1252.']/u', function (array $m): string {
            if (isset(self::EQUIVALENTS[$m[0]])) {
                return self::EQUIVALENTS[$m[0]];
            }
            // Lettre étrangère : translittérée (ł → l) ; symbole ou émoji sans équivalent : retiré plutôt qu'un « ? ».
            $ascii = Str::ascii($m[0]);

            return $ascii !== '' ? $ascii : (preg_match('/[\p{L}\p{N}]/u', $m[0]) ? $m[0] : '');
        }, $html) ?? $html;
    }
}
