<?php

declare(strict_types=1);

namespace Dancecolor\Cart;

use InvalidArgumentException;

final class InvalidCart extends InvalidArgumentException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
