<?php

namespace App\services;

final class ReportPdf
{
    public static function make(array $records, array $filters): string
    {
        $chunks = array_chunk($records, 25);
        if (!$chunks) {
            $chunks = [[]];
        }

        $pages = [];
        $totalPages = count($chunks);

        foreach ($chunks as $pageIndex => $chunk) {
            $content = self::pageHeader($filters);
            $content .= self::tableHeader();
            $y = 637;

            foreach ($chunk as $index => $record) {
                if (($index % 2) === 1) {
                    $content .= self::rect(38, $y - 5, 519, 22, '0.97 0.95 0.92');
                }

                $timestamp = strtotime((string) ($record['recorded_at'] ?? ''));
                $values = [
                    self::fit((string) ($record['name'] ?? 'Funcionário não identificado'), 27),
                    $timestamp ? date('d/m/Y', $timestamp) : '-',
                    $timestamp ? date('H:i:s', $timestamp) : '-',
                    self::fit(self::typeLabel((string) ($record['record_type'] ?? '')), 18),
                    self::fit(ucfirst((string) ($record['method'] ?? '-')), 12),
                ];

                $positions = [45, 300, 385, 445, 520];
                foreach ($values as $i => $value) {
                    $content .= self::text($positions[$i], $y, $value, 8, '0.20 0.17 0.15');
                }
                $y -= 24;
            }

            if (!$chunk) {
                $content .= self::text(45, 620, 'Nenhuma marcacao encontrada para os filtros selecionados.', 9, '0.35 0.31 0.28');
            }

            $content .= self::text(40, 35, 'Lidy Modas | Relatorio gerado pelo sistema de ponto', 8, '0.45 0.40 0.36');
            $content .= self::text(500, 35, 'Pagina ' . ($pageIndex + 1) . '/' . $totalPages, 8, '0.45 0.40 0.36');
            $pages[] = $content;
        }

        return self::buildPdf($pages);
    }

    private static function pageHeader(array $filters): string
    {
        $content = self::rect(0, 735, 595, 107, '0.20 0.15 0.12');
        $content .= self::rect(0, 731, 595, 4, '0.76 0.61 0.36');
        $content .= self::text(40, 800, 'LIDY MODAS', 19, '0.91 0.81 0.62', true);
        $content .= self::text(40, 778, 'RELATORIO DE MARCACOES DE PONTO', 10, '1 1 1', true);

        $start = self::formatDate((string) ($filters['start'] ?? ''));
        $end = self::formatDate((string) ($filters['end'] ?? ''));
        $content .= self::text(40, 710, 'Periodo: ' . $start . ' a ' . $end, 9, '0.20 0.17 0.15');
        $content .= self::text(40, 694, 'Funcionario: ' . self::fit((string) ($filters['employee'] ?? 'Todos'), 55), 9, '0.20 0.17 0.15');
        $content .= self::text(40, 678, 'Tipo: ' . self::fit((string) ($filters['type'] ?? 'Todos'), 55), 9, '0.20 0.17 0.15');
        return $content;
    }

    private static function tableHeader(): string
    {
        $content = self::rect(38, 646, 519, 24, '0.76 0.61 0.36');
        foreach ([[45, 'FUNCIONARIO'], [300, 'DATA'], [385, 'HORARIO'], [445, 'TIPO'], [520, 'METODO']] as [$x, $label]) {
            $content .= self::text($x, 654, $label, 7, '0.16 0.13 0.11', true);
        }
        return $content;
    }

    private static function typeLabel(string $type): string
    {
        return function_exists('record_type_label')
            ? record_type_label($type)
            : ucwords(str_replace('_', ' ', $type));
    }

    private static function formatDate(string $date): string
    {
        $timestamp = strtotime($date);
        return $timestamp ? date('d/m/Y', $timestamp) : '-';
    }

    private static function fit(string $value, int $max): string
    {
        $value = trim($value);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value);
            if ($converted !== false) {
                $value = $converted;
            }
        }
        return strlen($value) > $max ? substr($value, 0, max(0, $max - 3)) . '...' : $value;
    }

    private static function text(int $x, int $y, string $value, int $size, string $color, bool $bold = false): string
    {
        $font = $bold ? 'F2' : 'F1';
        $escaped = str_replace(["\\", "(", ")", "\r", "\n"], ["\\\\", "\\(", "\\)", '', ' '], $value);
        return "BT /{$font} {$size} Tf {$color} rg 1 0 0 1 {$x} {$y} Tm ({$escaped}) Tj ET\n";
    }

    private static function rect(int $x, int $y, int $w, int $h, string $color): string
    {
        return "{$color} rg {$x} {$y} {$w} {$h} re f\n";
    }

    private static function buildPdf(array $pageContents): string
    {
        $objects = [];
        $pageIds = [];
        $nextId = 5;
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';

        foreach ($pageContents as $content) {
            $pageId = $nextId++;
            $streamId = $nextId++;
            $pageIds[] = $pageId;
            $objects[$streamId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $streamId . ' 0 R >>';
        }

        $kids = implode(' ', array_map(static fn($id) => $id . ' 0 R', $pageIds));
        $objects[2] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . count($pageIds) . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        $maxId = max(array_keys($objects));

        for ($i = 1; $i <= $maxId; $i++) {
            $offsets[$i] = strlen($pdf);
            $pdf .= $i . " 0 obj\n" . ($objects[$i] ?? 'null') . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        return $pdf . "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";
    }
}