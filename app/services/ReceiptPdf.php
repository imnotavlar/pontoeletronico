<?php
namespace App\services;

final class ReceiptPdf
{
    private static function text(string $value): string
    {
        $value = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value) ?: $value;
        return str_replace(["\\", "(", ")", "\r", "\n"], ["\\\\", "\\(", "\\)", '', ' '], $value);
    }

    private static function putText(string &$stream, float $x, float $y, string $value, int $size = 10, string $font = 'F1', array $color = [0.17, 0.10, 0.08]): void
    {
        $stream .= sprintf("BT /%s %d Tf %.3f %.3f %.3f rg 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n", $font, $size, $color[0], $color[1], $color[2], $x, $y, self::text($value));
    }

    public static function make(array $data): string
    {
        $stream = "q 0.984 0.973 0.945 rg 0 0 595 842 re f Q\n";
        // Cabeçalho institucional
        $stream .= "q 0.169 0.102 0.078 rg 0 690 595 152 re f Q\n";
        $stream .= "q 0.788 0.604 0.239 rg 0 686 595 4 re f Q\n";
        // Logo oficial (PNG original convertido para JPEG com fundo da marca,
        // para manter compatibilidade com o gerador de PDF sem bibliotecas externas).
        $stream .= "q 150 0 0 90 42 718 cm /Logo Do Q\n";
        self::putText($stream, 220, 773, 'SISTEMA DE CONTROLE DE JORNADA', 8, 'F1', [0.96, 0.89, 0.73]);
        self::putText($stream, 220, 744, 'COMPROVANTE DE REGISTRO DE PONTO', 10, 'F2', [1, 1, 1]);

        // Identificação da marcação
        self::putText($stream, 42, 650, 'REGISTRO CONFIRMADO', 9, 'F2', [0.60, 0.42, 0.16]);
        self::putText($stream, 42, 612, $data['type_label'] ?? 'Marcação de ponto', 20, 'F2');
        self::putText($stream, 42, 586, 'Data', 8, 'F1', [0.48, 0.40, 0.35]);
        self::putText($stream, 42, 558, $data['date'] ?? '', 13, 'F2');
        self::putText($stream, 230, 586, 'Horário', 8, 'F1', [0.48, 0.40, 0.35]);
        self::putText($stream, 230, 558, $data['time'] ?? '', 13, 'F2');
        $stream .= "q 0.86 0.80 0.70 RG 42 535 m 553 535 l S Q\n";

        self::putText($stream, 42, 505, 'DADOS DO FUNCIONÁRIO', 9, 'F2', [0.60, 0.42, 0.16]);
        self::putText($stream, 42, 476, 'Nome', 8, 'F1', [0.48, 0.40, 0.35]);
        self::putText($stream, 42, 456, $data['employee'] ?? 'Não informado', 11, 'F2');
        self::putText($stream, 42, 424, 'CPF', 8, 'F1', [0.48, 0.40, 0.35]);
        self::putText($stream, 42, 404, $data['cpf'] ?? 'Não informado', 10);
        self::putText($stream, 310, 424, 'Matrícula', 8, 'F1', [0.48, 0.40, 0.35]);
        self::putText($stream, 310, 404, $data['registration'] ?? 'Não informada', 10);
        $stream .= "q 0.86 0.80 0.70 RG 42 380 m 553 380 l S Q\n";

        self::putText($stream, 42, 350, 'DETALHES DA MARCAÇÃO', 9, 'F2', [0.60, 0.42, 0.16]);
        self::putText($stream, 42, 320, 'Identificador', 8, 'F1', [0.48, 0.40, 0.35]);
        self::putText($stream, 42, 300, '#' . ($data['record_id'] ?? ''), 10, 'F2');
        self::putText($stream, 230, 320, 'Método', 8, 'F1', [0.48, 0.40, 0.35]);
        self::putText($stream, 230, 300, $data['method'] ?? 'Não informado', 10);
        self::putText($stream, 42, 267, 'Dispositivo', 8, 'F1', [0.48, 0.40, 0.35]);
        self::putText($stream, 42, 247, $data['device_id'] ?? 'Não informado', 10);

        // Rodapé
        $stream .= "q 0.169 0.102 0.078 rg 0 0 595 145 re f Q\n";
        $stream .= "q 0.788 0.604 0.239 rg 0 145 595 3 re f Q\n";
        self::putText($stream, 42, 112, 'COMPROVANTE ELETRÔNICO', 9, 'F2', [0.96, 0.89, 0.73]);
        self::putText($stream, 42, 88, 'Este documento apresenta os dados da marcação armazenados no sistema.', 9, 'F1', [1, 1, 1]);
        self::putText($stream, 42, 70, 'Guarde-o para consulta. Em caso de divergência, procure o responsável pelo RH.', 8, 'F1', [0.90, 0.86, 0.80]);
        self::putText($stream, 42, 35, 'Lidy Modas', 8, 'F1', [0.96, 0.89, 0.73]);

        $logoPath = dirname(__DIR__, 2) . '/public/assets/images/logo-comprovante.jpg';
        $logo = is_file($logoPath) ? file_get_contents($logoPath) : false;
        $image = $logo ?: '';
        $imageInfo = $logo ? getimagesize($logoPath) : [0, 0];
        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);

        $objects = [];
        $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> /XObject << /Logo 6 0 R >> >> /Contents 7 0 R >>';
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[] = "<< /Type /XObject /Subtype /Image /Width {$width} /Height {$height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($image) . ">>\nstream\n" . $image . "\nendstream";
        $objects[] = '<< /Length ' . strlen($stream) . ">>\nstream\n" . $stream . "\nendstream";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $pdf;
    }
}