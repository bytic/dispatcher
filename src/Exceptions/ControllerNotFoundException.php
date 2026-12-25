<?php

declare(strict_types=1);

namespace Nip\Dispatcher\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The request asks for a controller or an action that does not exist. Shown as a 404 page.
 */
class ControllerNotFoundException extends InvalidCommandException implements HttpExceptionInterface
{
    public function getStatusCode(): int
    {
        return 404;
    }

    public function getHeaders(): array
    {
        return [];
    }
}
