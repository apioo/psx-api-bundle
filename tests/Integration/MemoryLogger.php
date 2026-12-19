<?php

declare(strict_types=1);

namespace PSX\ApiBundle\Tests\Integration;

use Psr\Log\AbstractLogger;

class MemoryLogger extends AbstractLogger
{
    /**
     * @var list<\Throwable>
     */
    public array $exceptions = [];

    public function log($level, \Stringable|string $message, array $context = []): void
    {
        if (isset($context['exception'])) {
            $this->exceptions[] = $context['exception'];
        }
    }
}
