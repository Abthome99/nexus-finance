<?php

namespace Tests\Support;

/**
 * [E2E TEST] Génère un VRAI PDF minimal (une page, texte non scanné) pour tester
 * l'extraction pdftotext sans dépendance externe. Structure PDF 1.4 uncompressed.
 */
class PdfFixture
{
    public static function make(array $lines, string $title = 'Relevé de compte TEST'): string
    {
        // Contenu du flux : texte positionné ligne par ligne (Helvetica de base).
        $content = "BT\n/F1 11 Tf\n1 TL\n";
        $y = 720;
        $content .= "1 0 0 1 40 ".($y + 30)." Tm\n(".$title.") Tj\n";
        foreach ($lines as $line) {
            $escaped = str_replace(['\\', '(' , ')'], ['\\\\', '\\(', '\\)'], $line);
            $content .= "1 0 0 1 40 ".$y." Tm\n(".$escaped.") Tj\n";
            $y -= 18;
        }
        $content .= "ET";

        $objects = [];
        $objects[1] = "<</Type /Catalog /Pages 2 0 R>>";
        $objects[2] = "<</Type /Pages /Kids [3 0 R] /Count 1>>";
        $objects[3] = "<</Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources <</Font <</F1 4 0 R>>>> /Contents 5 0 R>>";
        $objects[4] = "<</Type /Font /Subtype /Type1 /BaseFont /Helvetica>>";
        $objects[5] = "<</Length ".strlen($content).">>\nstream\n".$content."\nendstream";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num." 0 obj\n".$body."\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        for ($num = 1; $num <= 5; $num++) {
            $pdf .= str_pad((string) $offsets[$num], 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }
        $pdf .= "trailer\n<</Size 6 /Root 1 0 R>>\nstartxref\n".$xrefPos."\n%%EOF";

        return $pdf;
    }
}