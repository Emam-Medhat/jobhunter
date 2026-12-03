<?php

namespace App\Services\Cv;

use App\Models\Cv;
use DOMDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use ZipArchive;

/** Pulls plain text out of a stored CV. No OCR: a scanned PDF has no text layer and is reported as such. */
class TextExtractor
{
    public const MAX_CHARS = 200000;

    public static function extract(Cv $cv): string
    {
        $path = Storage::disk(Cv::DISK)->path($cv->storage_path);
        if (! is_file($path)) { throw new RuntimeException('The stored file is missing.'); }
        $text = $cv->mime === 'application/pdf' ? self::pdf($path) : self::docx($path);
        $text = trim(preg_replace("/[ \t]+\n/", "\n", str_replace(["\r\n", "\r", "\f"], "\n", $text)));
        $text = mb_substr(preg_replace("/\n{3,}/", "\n\n", $text), 0, self::MAX_CHARS);
        if (mb_strlen($text) < 20) {
            throw new RuntimeException('No readable text found. Scanned or image-only files are not supported (no OCR).');
        }

        return $text;
    }

    private static function pdf(string $path): string
    {
        // Argument array, no shell. Poppler's pdftotext must be installed on the server.
        $r = Process::timeout(30)->run(['pdftotext', '-layout', '-enc', 'UTF-8', '-q', $path, '-']);
        if (! $r->successful()) { throw new RuntimeException('The PDF could not be read.'); }

        return $r->output();
    }

    private static function docx(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) { throw new RuntimeException('The DOCX could not be opened.'); }
        $xml = $zip->getFromName('word/document.xml', 20 * 1024 * 1024);
        $zip->close();
        if ($xml === false) { throw new RuntimeException('The DOCX has no document body.'); }
        $dom = new DOMDocument();
        // Never load external entities or network resources from an uploaded file.
        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_PARSEHUGE)) { throw new RuntimeException('The DOCX could not be parsed.'); }
        $out = [];
        $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        foreach ($dom->getElementsByTagNameNS($ns, 'p') as $p) {
            $line = '';
            foreach ($p->getElementsByTagNameNS($ns, '*') as $n) {
                if ($n->localName === 't') { $line .= $n->textContent; }
                elseif ($n->localName === 'tab') { $line .= "\t"; }
                elseif ($n->localName === 'br') { $line .= "\n"; }
            }
            $out[] = $line;
        }

        return implode("\n", $out);
    }
}
