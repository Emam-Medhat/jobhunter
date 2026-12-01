<?php

namespace App\Services\Ai;

interface AiProvider
{
    public function name(): string;

    /** Returns the decoded JSON object the model produced plus token counts. Throws AiException. */
    public function completeJson(string $system, string $user): array;   // ['json' => array, 'tokens_in' => ?int, 'tokens_out' => ?int]
}
