<?php

declare(strict_types=1);

namespace tests\Support;

use Yii;
use yii\log\Logger;

/**
 * Counts the SELECT queries a request runs, to show a list or page doesn't run more as rows grow
 * (no N+1). Warm the request up first: the first one also loads RBAC and the schema.
 *
 * @phpstan-require-extends TestCase
 */
trait CountsQueries
{
    private function countQueries(callable $request): int
    {
        $logger = Yii::getLogger();
        $logger->flush();
        $logger->messages = [];
        $request();

        return count(array_filter(
            $this->loggedMessages(),
            static fn(array $message): bool => $message[1] === Logger::LEVEL_PROFILE_BEGIN && str_starts_with($message[2], 'yii\db\Command::query'),
        ));
    }

    /**
     * @return array<array{mixed, int, string, float, array<mixed>, int}>
     */
    private function loggedMessages(): array
    {
        return Yii::getLogger()->messages;
    }
}
