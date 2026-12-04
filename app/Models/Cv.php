<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Cv extends Model
{
    public const DISK = 'local';   // storage/app/private, not web-reachable

    protected $guarded = [];
    protected $hidden = ['extracted_text', 'storage_path'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'size_bytes' => 'integer', 'version' => 'integer'];
    }

    public function parsed() { return $this->hasOne(CvParsed::class); }

    public function analyses() { return $this->hasMany(CvAnalysis::class)->orderByDesc('id'); }

    public function user() { return $this->belongsTo(User::class); }

    /** Permanently removes the stored file and the row (with whatever text was extracted from it). */
    public function purge(): void
    {
        Storage::disk(self::DISK)->delete($this->storage_path);
        $this->delete();
    }

    /** A CV is private: its download link is signed and expires after 10 minutes. The route still checks the owner. */
    public function downloadUrl(): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('cvs.download', now()->addMinutes(10), ['cv' => $this->id]);
    }
}
