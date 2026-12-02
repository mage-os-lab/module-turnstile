<?php

declare(strict_types=1);

namespace MageOS\Turnstile\Model;

use Psr\Log\LoggerInterface;

/**
 * Logs a given condition once per request (the shared instance lives as long as the request).
 */
class OncePerRequestLogger
{
    /**
     * @var array<string, true>
     */
    private array $logged = [];

    /**
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param string $id
     * @param string $message
     * @return void
     */
    public function warning(string $id, string $message): void
    {
        if ($this->markLogged($id)) {
            $this->logger->warning($message);
        }
    }

    /**
     * @param string $id
     * @param string $message
     * @return void
     */
    public function critical(string $id, string $message): void
    {
        if ($this->markLogged($id)) {
            $this->logger->critical($message);
        }
    }

    /**
     * @param string $id
     * @return bool True when the id had not been logged yet
     */
    private function markLogged(string $id): bool
    {
        if (isset($this->logged[$id])) {
            return false;
        }
        $this->logged[$id] = true;
        return true;
    }
}
