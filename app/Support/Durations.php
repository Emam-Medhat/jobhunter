<?php

namespace App\Support;

/** A stored duration in milliseconds, rounded and written in the reader's language ("17 ثانية", "17 seconds"). */
class Durations
{
    public static function format(?int $ms): string
    {
        if ($ms === null) {
            return '-';
        }
        if ($ms < 1000) {
            $n = max(1, $ms);

            return trans_choice(':count millisecond|:count milliseconds', $n, ['count' => $n]);
        }
        $seconds = (int) round($ms / 1000);
        if ($seconds < 60) {
            return trans_choice(':count second|:count seconds', $seconds, ['count' => $seconds]);
        }
        $minutes = (int) round($seconds / 60);
        if ($minutes < 60) {
            return trans_choice(':count minute|:count minutes', $minutes, ['count' => $minutes]);
        }
        $hours = (int) round($minutes / 60);

        return trans_choice(':count hour|:count hours', $hours, ['count' => $hours]);
    }
}
