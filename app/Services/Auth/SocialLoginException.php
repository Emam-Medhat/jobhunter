<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * A sign-in that cannot continue. The message is written for the person, not for a log, and is
 * shown as-is on the sign-in page. The reason is for the audit trail and the tests.
 */
class SocialLoginException extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'failed')
    {
        parent::__construct($message);
    }
}
