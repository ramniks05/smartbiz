<?php

namespace App\Modules\BusinessTemplate;

use InvalidArgumentException;

class UnknownBusinessTemplateException extends InvalidArgumentException
{
    public static function forCode(string $code): self
    {
        return new self("No business template is registered for [{$code}].");
    }
}
