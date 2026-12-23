<?php

namespace Plugins\Kepegawaian\Src;

/**
 * Pembuat dokumen Word (.docx) sederhana: judul, paragraf, dan tabel.
 * Hanya memakai ZipArchive, tanpa library eksternal.
 */
class WordReport
{
    private $blocks = [];

    public function heading($text, $size = 14, $align = 'center')
    {
        $this->blocks[] = $this->paragraphXml($text, [
            'size' => $size,
            'align' => $align,
            'bold' => true,
            'after' => 80,
        ]);
    }

    public function paragraph($text, $opts = [])
    {
        $this->blocks[] = $this->paragraphXml($text, $opts);
    }

    public function spacer($size = 8)
    {
        $this->blocks[] = '<w:p><w:pPr><w:spacing w:after="' . ((int) $size * 20) . '"/></w:pPr></w:p>';
    }

    /**
     * @param array $rows    Baris tabel; setiap sel berupa string/angka.
     * @param array $widths  Lebar kolom dalam persen.
     * @param bool  $header  Baris pertama dianggap header (tebal + diulang tiap halaman).
     * @param bool  $borders Tampilkan garis tabel.
     */
    public function table($rows, $widths = [], $header = true, $borders = true)
    {
        if (empty($rows)) {
            return;
        }
        $colCount = 0;
        foreach ($rows as $row) {
            $colCount = max($colCount, count($row));
        }
        if (empty($widths) || count($widths) !== $colCount) {
            $widths = array_fill(0, $colCount, 100 / max(1, $colCount));
        }
        $totalWidth = 0;
        foreach ($widths as $w) {
            $totalWidth += $w;
        }
        if ($totalWidth <= 0) {
            $totalWidth = 100;
        }

        $xml = '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/>';
        if ($borders) {
            $xml .= '<w:tblBorders>';
            foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side) {
                $xml .= '<w:' . $side . ' w:val="single" w:sz="4" w:space="0" w:color="808080"/>';
            }
            $xml .= '</w:tblBorders>';
        }
        $xml .= '</w:tblPr><w:tblGrid>';
        foreach ($widths as $w) {
            $xml .= '<w:gridCol w:w="' . (int) round($w / $totalWidth * 9360) . '"/>';
        }
        $xml .= '</w:tblGrid>';

        foreach ($rows as $ri => $cells) {
            $isHead = $header && $ri === 0;
            $xml .= '<w:tr>';
            if ($isHead) {
                $xml .= '<w:trPr><w:tblHeader/></w:trPr>';
            }
            $ci = 0;
            foreach ($cells as $cell) {
                $w = isset($widths[$ci]) ? $widths[$ci] : (100 / max(1, $colCount));
                $xml .= '<w:tc><w:tcPr><w:tcW w:w="' . (int) round($w / $totalWidth * 9360) . '" w:type="dxa"/></w:tcPr>';
                $xml .= $this->paragraphXml($cell, [
                    'size' => 9,
                    'bold' => $isHead,
                    'after' => 0,
                ]);
                $xml .= '</w:tc>';
                $ci++;
            }
            $xml .= '</w:tr>';
        }
        $xml .= '</w:tbl>';
        // Paragraf kosong setelah tabel agar Word tidak menggabungkan tabel berikutnya.
        $xml .= '<w:p><w:pPr><w:spacing w:after="80"/></w:pPr></w:p>';

        $this->blocks[] = $xml;
    }

    public function download($filename)
    {
        $tmp = tempnam(sys_get_temp_dir(), 'docx');
        $this->save($tmp);

        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    /**
     * Simpan dokumen ke path tertentu (dipakai juga untuk pengujian).
     */
    public function save($path)
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('Ekstensi ZipArchive tidak aktif di server.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat file Word di ' . $path);
        }

        $zip->addFromString('[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '</Types>');

        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>');

        $zip->addFromString('word/document.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body>' . implode('', $this->blocks)
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
            . '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="708" w:footer="708" w:gutter="0"/>'
            . '</w:sectPr></w:body></w:document>');

        $zip->close();
    }

    private function paragraphXml($text, $opts = [])
    {
        $size = isset($opts['size']) ? (int) $opts['size'] : 11;
        $align = isset($opts['align']) ? (string) $opts['align'] : 'left';
        $bold = !empty($opts['bold']);
        $italic = !empty($opts['italic']);
        $after = isset($opts['after']) ? (int) $opts['after'] : 40;

        $xml = '<w:p><w:pPr><w:spacing w:after="' . $after . '"/>';
        if ($align !== 'left') {
            $xml .= '<w:jc w:val="' . $this->esc($align) . '"/>';
        }
        $xml .= '</w:pPr><w:r><w:rPr>';
        $xml .= '<w:rFonts w:ascii="Arial" w:hAnsi="Arial"/>';
        if ($bold) {
            $xml .= '<w:b/>';
        }
        if ($italic) {
            $xml .= '<w:i/>';
        }
        $xml .= '<w:sz w:val="' . ($size * 2) . '"/><w:szCs w:val="' . ($size * 2) . '"/></w:rPr>';
        $xml .= '<w:t xml:space="preserve">' . $this->esc($text) . '</w:t></w:r></w:p>';

        return $xml;
    }

    private function esc($text)
    {
        return htmlspecialchars((string) $text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
