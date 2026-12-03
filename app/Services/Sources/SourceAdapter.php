<?php

namespace App\Services\Sources;

interface SourceAdapter
{
    public function key(): string;

    /** Yield normalised job arrays (see JobIngestor::REQUIRED). Throws on transport failure. */
    public function fetch(): iterable;
}
