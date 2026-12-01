<?php

namespace App\Services\Jobs;

/** Job descriptions come from third parties. Keep basic formatting only and drop everything else. */
class HtmlSanitizer
{
    public static function clean(?string $html): string
    {
        if (blank($html)) { return ''; }
        $html = preg_replace('#<(script|style|iframe|object|embed|svg|math)\b.*?</\1\s*>#is', '', $html);
        $html = strip_tags($html, '<p><br><ul><ol><li><strong><b><em><i><h2><h3><h4><blockquote>');
        // remove every attribute from the tags that remain
        $html = preg_replace('#<([a-z0-9]+)\b[^>]*?(/?)>#i', '<$1$2>', $html);

        return trim($html);
    }
}
