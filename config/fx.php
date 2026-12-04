<?php

/**
 * Fixed, APPROXIMATE conversion rates to USD, used only to compare salaries (always shown as estimates).
 * These are NOT live rates and were NOT fetched from a rate provider. 'as_of' is the date this table was written into the code.
 * Review it, or replace it with a provider that has verified terms, before relying on the USD figures.
 */
return [
    'reviewed' => null,
    'source' => 'Static table in config/fx.php (approximate, not from a rate provider)',
    'as_of' => '2026-12-02',
    // Source keys whose adapter keeps a salary only when the source says it is annual (Himalayas API reference: salaryPeriod defaults to annual and the adapter drops every other period).
    'annual_only_sources' => ['himalayas'],
    'to_usd' => [
        'USD' => 1.0, 'EUR' => 1.08, 'GBP' => 1.27, 'CAD' => 0.73, 'AUD' => 0.65, 'INR' => 0.012,
        'AED' => 0.2723, 'SAR' => 0.2667, 'QAR' => 0.2747, 'KWD' => 3.25, 'BHD' => 2.65, 'OMR' => 2.60, 'EGP' => 0.02,
    ],
];
