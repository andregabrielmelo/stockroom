<?php

declare(strict_types=1);

namespace app\domain\inventory\services;

use app\core\exceptions\ValidationException;
use app\domain\inventory\models\StockMovement;
use LogicException;

/**
 * Products' stock (ADR 019), and its only writer: every physical change is a StockMovement and its
 * effect on the StockBalance, and every reservation a StockReservation and its effect on
 * `reserved`, written together while the balance rows are locked (in ascending product id, so
 * two transactions never deadlock). on_hand never goes under what confirmed orders have reserved.
 *
 * Bound to StockService in config/common.php (ADR 006); inject this interface.
 */
interface StockServiceInterface
{
    /**
     * Goods arrived: adds $quantity to the product's stock.
     *
     * @throws ValidationException the product doesn't exist or is deleted
     */
    public function receive(int $productId, int $quantity, ?string $note): StockMovement;

    /**
     * A count corrected the stock: adds $delta (negative to remove), with the reason in $note.
     *
     * @throws ValidationException the product doesn't exist or is deleted, or the stock would go
     *                             under what's reserved
     */
    public function adjust(int $productId, int $delta, string $note): StockMovement;

    /**
     * Holds stock for a confirmed order: for each product, a StockReservation and that much more
     * `reserved` on its balance, for every product or for none. Call it inside the transaction that
     * confirms the order.
     *
     * @param array<int, int> $quantities the quantity of each product, by product id
     *
     * @throws ValidationException (on `lines`) a product hasn't that much available: nothing is
     *                             reserved, and each short product is listed
     * @throws LogicException outside a transaction, or for a product without a balance
     */
    public function reserve(int $orderId, array $quantities): void;

    /**
     * Gives back what an order holds (it was cancelled): its reservations go, and `reserved` goes
     * down with them; what's on hand doesn't change.
     *
     * @throws LogicException outside a transaction
     */
    public function release(int $orderId): void;

    /**
     * Ships what an order holds: releases its reservations as release() does, and records a
     * shipment movement for each, referencing the order, which takes the units off on hand.
     *
     * @throws LogicException outside a transaction
     */
    public function ship(int $orderId): void;
}
