<?php

declare(strict_types=1);

namespace app\domain\inventory\services;

use app\domain\inventory\models\StockMovement;

/**
 * A stock movement StockService recorded, or found already recorded under the request's
 * idempotency key (`replayed`): the client's retry, which changed nothing.
 *
 * Both outcomes give the client the same movement, but not the same answer: a new one is a 201
 * with a Location, a replay a 200 without one, since it creates nothing. Only the service knows
 * which happened (a movement it saved and one it found look alike: both have an id, neither is
 * a new record, and a second lookup from the controller could race a concurrent retry), and the
 * service can't set the status itself, since domain code never touches `response` (ADR 026). So
 * it says what happened and StockMovementsController turns that into HTTP. A class rather than
 * an array keeps both fields typed for PHPStan.
 */
final readonly class RecordedMovement
{
    public function __construct(
        public StockMovement $movement,
        public bool $replayed,
    ) {}
}
