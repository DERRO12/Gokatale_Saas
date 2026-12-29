<?php

namespace App\Services;

/** Why a free AI service could not answer, in words the super admin can act on. */
class FreeAiException extends \RuntimeException
{
    /** @param  int  $pause  seconds to leave this service alone */
    public function __construct(string $message, int $status = 0, public readonly int $pause = 0)
    {
        parent::__construct($message, $status);
    }
}
