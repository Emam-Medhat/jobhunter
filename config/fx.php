<?php

/**
 * Fixed, APPROXIMATE conversion rates to USD, used only to compare salaries (shown as estimates).
 * Not live rates and not verified against a rate provider: review before relying on them. Set the date when you review.
 */
return [
    'reviewed' => null,
    'to_usd' => [
        'USD' => 1.0, 'EUR' => 1.08, 'GBP' => 1.27, 'CAD' => 0.73, 'AUD' => 0.65, 'INR' => 0.012,
        'AED' => 0.2723, 'SAR' => 0.2667, 'QAR' => 0.2747, 'KWD' => 3.25, 'BHD' => 2.65, 'OMR' => 2.60, 'EGP' => 0.02,
    ],
];
