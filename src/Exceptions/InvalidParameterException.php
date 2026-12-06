<?php

declare(strict_types=1);

namespace Naf\Exceptions;

final class InvalidParameterException extends HttpException
{
    public function __construct()
    {
        parent::__construct('Invalid request parameter.', 400);
    }
}
