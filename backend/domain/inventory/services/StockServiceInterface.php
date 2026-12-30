<?php

declare(strict_types=1);

namespace app\domain\inventory\services;

use app\core\exceptions\ValidationException;
use app\domain\inventory\enums\StockMovementType;
use app\domain\inventory\models\StockBalance;
use app\domain\inventory\models\StockMovement;
use LogicException;

/**
 * A product's physical stock (ADR 022): every change is a StockMovement and its effect on the
 * StockBalance, written together in one transaction while the balance row is locked. on_hand never
 * goes under what confirmed orders have reserved.
 *
 * Bound to StockService in config/common.php (ADR 003); inject this interface.
 */
interface StockServiceInterface
{
    /**
     * Goods arrived: adds $quantity to the product's stock. A request with an idempotency key
     * already used gets the movement that key recorded, and changes nothing.
     *
     * @throws ValidationException the product doesn't exist or is deleted, or the key was used
     *                             for something else
     */
    public function receive(int $productId, int $quantity, ?string $note, ?string $idempotencyKey): RecordedMovement;

    /**
     * A count corrected the stock: adds $delta (negative to remove), with the reason in $note.
     *
     * @throws ValidationException the product doesn't exist or is deleted, the stock would go
     *                             under what's reserved, or the key was used for something else
     */
    public function adjust(int $productId, int $delta, string $note, ?string $idempotencyKey): RecordedMovement;

    /**
     * Locks the products' balances (SELECT ... FOR UPDATE) in ascending product id, so two
     * transactions that lock overlapping products wait for each other instead of deadlocking.
     * Call it inside a transaction.
     *
     * @param list<int> $productIds
     *
     * @return array<int, StockBalance> by product id
     *
     * @throws LogicException outside a transaction, or for a product without a balance
     */
    public function lockBalances(array $productIds): array;

    /**
     * Records a movement and applies it to a balance lockBalances() locked.
     *
     * @param array{string, int}|null $reference what caused it: [type, id]
     *
     * @throws ValidationException the stock would go under what's reserved
     */
    public function move(
        StockBalance $balance,
        StockMovementType $type,
        int $delta,
        ?string $note,
        ?array $reference = null,
        ?string $idempotencyKey = null,
    ): StockMovement;
}
