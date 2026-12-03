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
        // La police du PDF (Helvetica, jeu WinAnsi) n'a ni le signe moins typographique ni la flèche.
        array_walk_recursive($donnees, function (&$valeur) {
            if (is_string($valeur)) {
                $valeur = str_replace(['−', '→'], ['-', '>'], $valeur);
            }
        });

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
        // Avec la comparaison à l'année précédente : deux colonnes de plus.
        $evolution = collect($donnees['indicateurs'])->contains(fn (array $ligne) => count($ligne) > 2);
        $colonnes = $evolution ? ['Indicateur', 'Valeur', 'En '.($donnees['comparaison'] ?? 'N-1'), 'Évolution'] : ['Indicateur', 'Valeur'];
        $feuille->fromArray($colonnes, null, 'A5')->getStyle($evolution ? 'A5:D5' : 'A5:B5')->applyFromArray($entete);
        $feuille->fromArray($donnees['indicateurs'], null, 'A6');
        $feuille->getColumnDimension('A')->setWidth(46);
        $feuille->getColumnDimension('B')->setWidth(32);
        if ($evolution) {
            $feuille->getColumnDimension('C')->setWidth(24);
            $feuille->getColumnDimension('D')->setWidth(14);
        }

        // Un onglet par tableau.
        $noms = [];
        foreach ($donnees['tableaux'] as $tableau) {
            // Nom d'onglet court quand le tableau en donne un, sinon tiré de son titre.
            $nom = self::nomOnglet($tableau['onglet'] ?? $tableau['titre'], $noms);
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
        // Deux-points remplacés par un tiret, parenthèses retirées, coupé à 31 caractères sans tiret ni espace final.
        $titre = preg_replace('/\s*:\s*/u', ' - ', preg_replace('/\s*\(.*?\)/u', '', $titre));
        $base = rtrim(mb_substr(trim(preg_replace('/[\\\\\/?*\[\]]/u', ' ', $titre)), 0, 31), ' -') ?: 'Tableau';
        $nom = $base;
        for ($i = 2; in_array(mb_strtolower($nom), $noms, true); $i++) {
            $nom = rtrim(mb_substr($base, 0, 28)).' '.$i;
        }
        $noms[] = mb_strtolower($nom);

        return $nom;
    }
}
