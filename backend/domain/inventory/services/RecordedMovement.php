<?php

declare(strict_types=1);

namespace app\domain\inventory\services;

use app\domain\inventory\models\StockMovement;

/**
 * A stock movement StockService recorded, or found already recorded under the request's
 * idempotency key (`replayed`): the client's retry, which changed nothing.
 */
final readonly class RecordedMovement
{
    public function __construct(
        public StockMovement $movement,
        public bool $replayed,
    ) {}
}
