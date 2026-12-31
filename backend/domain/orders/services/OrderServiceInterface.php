<?php

declare(strict_types=1);

namespace app\domain\orders\services;

use app\core\exceptions\ValidationException;
use app\domain\orders\models\Order;
use yii\db\StaleObjectException;

/**
 * The order transitions that move stock (ADR 023, ADR 029). Each runs in one transaction and saves
 * the order first: Order's rules refuse a transition its status doesn't allow (a 422 on `status`),
 * and the save matches only the `version` the client read, so an order changed since throws Yii's
 * StaleObjectException (a 409) before any stock is touched, whichever request changed it first (a
 * double click, a retry, another tab).
 *
 * Bound to OrderService in config/common.php (ADR 003); inject this interface.
 */
interface OrderServiceInterface
{
    /**
     * Draft → confirmed: freezes the prices and reserves the stock of every line, or of none.
     *
     * @throws ValidationException not a draft, no lines, a deleted product, or not enough stock available
     * @throws StaleObjectException
     */
    public function confirm(Order $order, int $version): Order;

    /**
     * Confirmed → shipped: the reserved units leave the stock, each as a shipment movement.
     *
     * @throws ValidationException the order isn't confirmed
     * @throws StaleObjectException
     */
    public function ship(Order $order, int $version): Order;

    /**
     * Draft or confirmed → cancelled: a confirmed order's reservations are released; what's on
     * hand doesn't change.
     *
     * @throws ValidationException the order is shipped or already cancelled
     * @throws StaleObjectException
     */
    public function cancel(Order $order, int $version): Order;
}
