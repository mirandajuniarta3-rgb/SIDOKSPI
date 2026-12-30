<?php
namespace App\Services;

final class OfficePreview
{
    public static function render(string $content, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sid_preview_');
        if ($path === false) throw new \RuntimeException('Temporary file unavailable');
        try {
            if (strlen($content) > 20 * 1024 * 1024 || file_put_contents($path, $content) === false) throw new \RuntimeException('Preview size limit');
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) throw new \RuntimeException('Invalid Office file');
            try {
                $size = 0;
                if ($zip->numFiles > 3000) throw new \RuntimeException('Archive limit');
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $size += $zip->statIndex($i)['size'];
                    if ($size > 50 * 1024 * 1024) throw new \RuntimeException('Archive size limit');
                }
                $body = $extension === 'docx' ? self::word($zip) : self::excel($path);
            } finally { $zip->close(); }
            return '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pratinjau berkas</title><style>body{font:14px/1.65 system-ui,sans-serif;color:#263449;background:#f1f5f9;margin:0;padding:20px}main{background:white;padding:24px;border:1px solid #dce4ee;border-radius:8px;overflow:auto}p{white-space:pre-wrap;overflow-wrap:anywhere}table{border-collapse:collapse;margin:12px 0;width:max-content;min-width:100%}td,th{border:1px solid #dce4ee;padding:6px 10px;white-space:pre-wrap;max-width:360px;overflow-wrap:anywhere}th{background:#eaf0f8}details{margin:12px 0;border:1px solid #dce4ee;padding:12px}summary{cursor:pointer;font-weight:bold}aside{color:#64748b;margin-bottom:16px}</style><main><aside>Pratinjau baca saja. Tata letak dapat berbeda dari Microsoft Office.</aside>'.$body.'</main></html>';
        } finally { @unlink($path); }
    }
    private static function esc(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private static function word(\ZipArchive $zip): string
    {
        $xml = $zip->getFromName('word/document.xml');
        if ($xml === false || stripos($xml, '<!DOCTYPE') !== false) throw new \RuntimeException('Invalid Word XML');
        $doc = new \DOMDocument();
        if (!$doc->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) throw new \RuntimeException('Invalid Word XML');
        $xp = new \DOMXPath($doc);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $out = ''; $count = 0;
        foreach ($xp->query('//w:body//w:p') as $paragraph) {
            if (++$count > 3000) { $out .= '<p>Pratinjau dibatasi. Unduh untuk isi lengkap.</p>'; break; }
            $text = '';
            foreach ($xp->query('.//w:t | .//w:tab | .//w:br', $paragraph) as $node) $text .= match($node->localName) {'tab'=>"\t", 'br'=>"\n", default=>$node->textContent};
            $out .= '<p>'.self::esc($text).'</p>';
        }
        return $out ?: '<p>Tidak ada teks yang dapat ditampilkan.</p>';
    }
    private static function excel(string $path): string
    {
        $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
        $reader->setReadDataOnly(true);
        $names = $reader->listWorksheetNames($path);
        $reader->setLoadSheetsOnly(array_slice($names, 0, 10));
        $reader->setReadFilter(new class implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter {
            public function readCell($columnAddress, $row, $worksheetName = ''): bool {
                return $row <= 200 && \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($columnAddress) <= 30;
            }
        });
        $book = $reader->load($path);
        try {
            $out = '<aside>Maksimal 10 sheet, 200 baris dan 30 kolom per sheet. Rumus tidak dihitung.</aside>';
            foreach ($book->getWorksheetIterator() as $i => $sheet) {
                $rows = min(200, $sheet->getHighestDataRow());
                $cols = min(30, \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn()));
                $out .= '<details'.($i === 0 ? ' open' : '').'><summary>'.self::esc($sheet->getTitle()).'</summary><table><tr><th>#</th>';
                for ($c=1;$c<=$cols;$c++) $out .= '<th>'.\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c).'</th>';
                $out .= '</tr>';
                for ($r=1;$r<=$rows;$r++) {
                    $out .= '<tr><th>'.$r.'</th>';
                    for ($c=1;$c<=$cols;$c++) {
                        $value = $sheet->getCellByColumnAndRow($c,$r)->getValue();
                        $out .= '<td>'.self::esc((string)$value).'</td>';
                    }
                    $out .= '</tr>';
                }
                $out .= '</table></details>';
            }
            return $out;
        } finally { $book->disconnectWorksheets(); }
    }
}