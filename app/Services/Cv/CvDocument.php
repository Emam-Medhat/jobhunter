<?php

namespace App\Services\Cv;

use App\Models\Cv;
use App\Models\CvParsed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/** Builds a plain DOCX from structured CV data and stores it as a new version next to the original. */
class CvDocument
{
    public static function text(array $d): string
    {
        $l = [$d['full_name'], trim(implode(' | ', array_filter([$d['email'], $d['phone'], $d['location']]))), ''];
        if ($d['summary'] !== '') { array_push($l, 'Professional Summary', $d['summary'], ''); }
        if ($d['skills']) { array_push($l, 'Skills', implode(', ', $d['skills']), ''); }
        if ($d['experience']) {
            $l[] = 'Work Experience';
            foreach ($d['experience'] as $e) {
                $l[] = trim($e['title'].($e['company'] !== '' ? ' - '.$e['company'] : ''));
                if ($e['start'] !== '' || $e['end'] !== '') { $l[] = trim($e['start'].' - '.$e['end'], ' -'); }
                foreach (array_filter(preg_split('/\n+/', $e['description'])) as $x) { $l[] = '- '.ltrim($x, '-• '); }
            }
            $l[] = '';
        }
        if ($d['education']) { $l[] = 'Education'; foreach ($d['education'] as $e) { $l[] = trim(implode(', ', array_filter([$e['degree'], $e['institution'], $e['year']]))); } $l[] = ''; }
        if ($d['certifications']) { $l[] = 'Certifications'; array_push($l, ...$d['certifications']); $l[] = ''; }
        if ($d['languages']) { $l[] = 'Languages'; $l[] = implode(', ', array_map(fn ($x) => $x['language'].($x['level'] !== '' ? " ({$x['level']})" : ''), $d['languages'])); $l[] = ''; }
        if ($d['projects']) { $l[] = 'Projects'; foreach ($d['projects'] as $p) { $l[] = trim($p['name'].($p['description'] !== '' ? ' - '.$p['description'] : '')); } }

        return trim(implode("\n", $l));
    }

    public static function createVersion(Cv $orig, array $data, string $label): Cv
    {
        $text = self::text($data);
        $body = '';
        foreach (explode("\n", $text) as $line) { $body .= '<w:p><w:r><w:t xml:space="preserve">'.htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</w:t></w:r></w:p>'; }
        $tmp = tempnam(sys_get_temp_dir(), 'cvx');
        $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $z->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>');
        $z->close();
        $path = 'cvs/'.$orig->user_id.'/'.Str::lower((string) Str::ulid()).'.docx';
        Storage::disk(Cv::DISK)->put($path, file_get_contents($tmp));
        $size = filesize($tmp); $hash = hash_file('sha256', $tmp); @unlink($tmp);

        DB::table('users')->where('id', $orig->user_id)->lockForUpdate()->first();
        $new = Cv::create(['user_id' => $orig->user_id, 'version' => (int) Cv::where('user_id', $orig->user_id)->max('version') + 1, 'label' => $label, 'original_name' => 'tailored-cv-v'.($orig->version).'.docx',
            'storage_path' => $path, 'mime' => CvStore::DOCX, 'size_bytes' => $size, 'sha256' => $hash, 'is_default' => false, 'extraction_status' => 'ok', 'extracted_text' => $text, 'derived_from_cv_id' => $orig->id]);
        CvParsed::create(['cv_id' => $new->id, 'data' => $data, 'parser_version' => 'optimized-from-v'.$orig->version, 'user_corrected' => true, 'corrected_at' => now()]);

        return $new;
    }
}
