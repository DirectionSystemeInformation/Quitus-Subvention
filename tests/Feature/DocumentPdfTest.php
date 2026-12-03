<?php

namespace Tests\Feature;

use App\Support\DocumentPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Tests\TestCase;

/**
 * Tous les PDF passent par DocumentPdf : les caractères absents des polices standard des PDF
 * (flèches, signe moins, ≥, espaces fines…) ne s'impriment plus « ? ».
 */
class DocumentPdfTest extends TestCase
{
    public function test_les_caracteres_absents_de_la_police_sont_remplaces(): void
    {
        $this->assertSame(
            "Montant : 1\u{00A0}500\u{00A0}000 FCFA -> 1\u{00A0}200\u{00A0}000 FCFA (-20 %), note >= 12 et <= 20.",
            DocumentPdf::caracteresLisibles("Montant : 1\u{202F}500\u{202F}000 FCFA → 1\u{202F}200\u{202F}000 FCFA (−20 %), note ≥ 12 et ≤ 20."));
        // Le jeu Windows-1252 est conservé tel quel : accents, €, guillemets, tirets, œ, points de suspension.
        $this->assertSame('« Œuvre » – 12 € — été… ‘ok’ • ½', DocumentPdf::caracteresLisibles('« Œuvre » – 12 € — été… ‘ok’ • ½'));
        // Accents décomposés recomposés, lettre étrangère translittérée, symbole sans équivalent retiré.
        $this->assertSame('Équipe Lódz validée Conforme', DocumentPdf::caracteresLisibles("E\u{0301}quipe Łódź valide\u{0301}e ✓Conforme"));
    }

    public function test_un_document_compose_en_dejavu_n_est_pas_modifie(): void
    {
        $html = '<style>body { font-family: "DejaVu Sans"; }</style><p>✓ Validé → transmis</p>';
        $this->assertSame($html, DocumentPdf::caracteresLisibles($html));
    }

    public function test_tous_les_pdf_passent_par_le_remplacement(): void
    {
        $pdf = Pdf::loadHTML('<p>Montant : avant → après (−12 %)</p>');

        $this->assertInstanceOf(DocumentPdf::class, $pdf);
        $this->assertStringContainsString('avant -> après (-12 %)', $pdf->getDomPDF()->getDom()->textContent);
        $this->assertStringStartsWith('%PDF-', $pdf->output());
    }
}
