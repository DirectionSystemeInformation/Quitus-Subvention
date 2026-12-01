<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * Export d'une page de statistiques : Excel (.xlsx, un onglet « Synthèse » puis un onglet par
 * tableau, nombres exploitables) ou PDF (rapport imprimable avec l'en-tête du Ministère).
 */
final class ExportStatistiques
{
    /**
     * @param  array{indicateurs: array, tableaux: array}  $donnees  voir Statistiques::pourExport()
     */
    public static function telecharger(string $format, string $titre, string $sousTitre, array $donnees, string $nomFichier): Response
    {
        return $format === 'pdf'
            ? self::pdf($titre, $sousTitre, $donnees, $nomFichier)
            : self::excel($titre, $sousTitre, $donnees, $nomFichier);
    }

    private static function pdf(string $titre, string $sousTitre, array $donnees, string $nomFichier): Response
    {
        return Pdf::loadView('pdf.statistiques', [
            'titre' => $titre, 'sousTitre' => $sousTitre, 'donnees' => $donnees, 'genereLe' => now(), 'auteur' => auth()->user(),
        ])->setPaper('a4')->download($nomFichier.'.pdf');
    }

    private static function excel(string $titre, string $sousTitre, array $donnees, string $nomFichier): Response
    {
        $classeur = new Spreadsheet();
        $classeur->getProperties()->setCreator('Plateforme Quitus')->setTitle($titre);
        $entete = ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '006233']]];

        // Onglet « Synthèse » : titre, filtres, chiffres clés.
        $feuille = $classeur->getActiveSheet()->setTitle('Synthèse');
        $feuille->setCellValue('A1', $titre)->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $feuille->setCellValue('A2', $sousTitre);
        $feuille->setCellValue('A3', 'Généré le '.now()->format('d/m/Y à H:i').' par '.(auth()->user()?->name ?? 'la plateforme'));
        $feuille->fromArray(['Indicateur', 'Valeur'], null, 'A5')->getStyle('A5:B5')->applyFromArray($entete);
        $feuille->fromArray($donnees['indicateurs'], null, 'A6');
        $feuille->getColumnDimension('A')->setWidth(42);
        $feuille->getColumnDimension('B')->setWidth(28);

        // Un onglet par tableau.
        $noms = [];
        foreach ($donnees['tableaux'] as $tableau) {
            $nom = self::nomOnglet($tableau['titre'], $noms);
            $feuille = $classeur->createSheet()->setTitle($nom);
            $feuille->setCellValue('A1', $tableau['titre'])->getStyle('A1')->getFont()->setBold(true)->setSize(12);
            $feuille->fromArray($tableau['colonnes'], null, 'A3');
            $derniere = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($tableau['colonnes']));
            $feuille->getStyle("A3:{$derniere}3")->applyFromArray($entete);
            $feuille->fromArray($tableau['lignes'], null, 'A4', true);
            foreach (range(1, count($tableau['colonnes'])) as $i) {
                $feuille->getColumnDimensionByColumn($i)->setAutoSize(true);
            }
            // Montants : séparateur de milliers.
            foreach ($tableau['colonnes'] as $i => $colonne) {
                if (str_contains($colonne, 'FCFA') || $colonne === 'Montant') {
                    $lettre = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
                    $feuille->getStyle($lettre.'4:'.$lettre.(3 + max(1, count($tableau['lignes']))))->getNumberFormat()->setFormatCode('#,##0');
                }
            }
            $feuille->freezePane('A4');
        }
        $classeur->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($classeur) {
            (new Xlsx($classeur))->save('php://output');
        }, $nomFichier.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Nom d'onglet Excel valide (31 caractères, sans : \ / ? * [ ]) et unique. */
    private static function nomOnglet(string $titre, array &$noms): string
    {
        $base = mb_substr(trim(preg_replace('/[:\\\\\/?*\[\]]/u', ' ', preg_replace('/\s*\(.*?\)/u', '', $titre))), 0, 31) ?: 'Tableau';
        $nom = $base;
        for ($i = 2; in_array(mb_strtolower($nom), $noms, true); $i++) {
            $nom = rtrim(mb_substr($base, 0, 28)).' '.$i;
        }
        $noms[] = mb_strtolower($nom);

        return $nom;
    }
}
