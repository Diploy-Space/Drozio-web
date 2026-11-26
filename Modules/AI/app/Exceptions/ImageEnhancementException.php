<?php

namespace Modules\AI\app\Exceptions;

use RuntimeException;

class ImageEnhancementException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
