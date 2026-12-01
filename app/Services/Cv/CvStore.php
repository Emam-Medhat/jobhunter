<?php

namespace App\Services\Cv;

use App\Models\Cv;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Validates, stores and manages CV files. File contents are never logged. */
class CvStore
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_PER_USER = 20;
    public const UPLOADS_PER_HOUR = 10;
    public const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    private const MAX_UNZIPPED = 50 * 1024 * 1024;

    /** @return string 'pdf'|'docx', or throws ValidationException. Looks at the real bytes, not the client's claims. */
    public static function detectType(string $path, string $clientName): string
    {
        $size = filesize($path);
        if ($size === false || $size === 0) { self::fail('The file is empty.'); }
        if ($size > self::MAX_BYTES) { self::fail('The file is larger than 5 MB.'); }
        $ext = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
        if (! in_array($ext, ['pdf', 'docx'], true)) { self::fail('Only PDF and DOCX files are accepted.'); }

        $head = (string) file_get_contents($path, false, null, 0, 1024);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';

        if ($ext === 'pdf') {
            if (! str_contains($head, '%PDF-') || $mime !== 'application/pdf') { self::fail('This file is not a valid PDF.'); }

            return 'pdf';
        }
        if (! str_starts_with($head, "PK\x03\x04") || ! in_array($mime, [self::DOCX, 'application/zip', 'application/octet-stream'], true)) {
            self::fail('This file is not a valid DOCX.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) { self::fail('This file is not a valid DOCX.'); }
        try {
            $total = 0; $hasDoc = false;
            for ($i = 0; $i < min($zip->numFiles, 2000); $i++) {
                $st = $zip->statIndex($i);
                $total += (int) ($st['size'] ?? 0);
                if (($st['name'] ?? '') === 'word/document.xml') { $hasDoc = true; }
            }
            if ($zip->numFiles > 2000 || $total > self::MAX_UNZIPPED) { self::fail('This DOCX is too large when unpacked.'); }
            if (! $hasDoc) { self::fail('This file is not a valid DOCX.'); }
        } finally { $zip->close(); }

        return 'docx';
    }

    public static function store(User $user, UploadedFile $file, ?string $label = null): Cv
    {
        $key = 'cv-upload:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::UPLOADS_PER_HOUR)) {
            self::fail('Too many uploads. Try again later.');
        }
        RateLimiter::hit($key, 3600);
        if (Cv::where('user_id', $user->id)->count() >= self::MAX_PER_USER) {
            self::fail('You reached the limit of '.self::MAX_PER_USER.' CV files. Delete one first.');
        }
        $type = self::detectType($file->getRealPath(), $file->getClientOriginalName());
        $mime = $type === 'pdf' ? 'application/pdf' : self::DOCX;
        $name = 'cvs/'.$user->id.'/'.Str::lower((string) Str::ulid()).'.'.$type;
        Storage::disk(Cv::DISK)->putFileAs('cvs/'.$user->id, $file, basename($name));

        $cv = DB::transaction(function () use ($user, $file, $label, $name, $mime) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $version = (int) Cv::where('user_id', $user->id)->max('version') + 1;
            $first = ! Cv::where('user_id', $user->id)->exists();

            return Cv::create([
                'user_id' => $user->id, 'version' => $version, 'label' => $label ? mb_substr(trim($label), 0, 120) : null,
                'original_name' => mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', basename($file->getClientOriginalName())), 0, 255),
                'storage_path' => $name, 'mime' => $mime, 'size_bytes' => (int) $file->getSize(),
                'sha256' => hash_file('sha256', $file->getRealPath()), 'is_default' => $first,
            ]);
        });
        \App\Jobs\ProcessCv::dispatch($cv->id);

        return $cv;
    }

    public static function makeDefault(Cv $cv): void
    {
        DB::transaction(function () use ($cv) {
            Cv::where('user_id', $cv->user_id)->where('is_default', true)->update(['is_default' => false]);
            $cv->forceFill(['is_default' => true])->save();
        });
    }

    /** Permanent deletion. If the default is removed, the newest remaining CV becomes the default. */
    public static function delete(Cv $cv): void
    {
        $uid = $cv->user_id; $wasDefault = $cv->is_default;
        $cv->purge();
        if ($wasDefault && ($next = Cv::where('user_id', $uid)->orderByDesc('version')->first())) { self::makeDefault($next); }
    }

    /** Deletes every CV file of a user (account deletion / erase request). */
    public static function purgeAllFor(int $userId): void
    {
        Cv::where('user_id', $userId)->get()->each->purge();
        Storage::disk(Cv::DISK)->deleteDirectory('cvs/'.$userId);
    }

    private static function fail(string $msg): never
    {
        throw ValidationException::withMessages(['file' => $msg]);
    }
}
