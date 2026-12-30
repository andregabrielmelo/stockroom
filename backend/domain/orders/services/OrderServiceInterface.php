<?php

declare(strict_types=1);

namespace app\domain\orders\services;

use app\core\exceptions\ValidationException;
use app\domain\orders\models\Order;
use yii\db\StaleObjectException;
use yii\web\ConflictHttpException;

/**
 * Orders and their effect on stock (ADR 023). Each method runs in one transaction. The order's
 * `version` is the one the client read: every write to an order raises it, so a version that is
 * no longer current is a 409 and nothing changes, whichever request changed the order first (a
 * double click, a retry, another tab). A ConflictHttpException when the order read is already
 * newer; Yii's StaleObjectException when another request changes it in between (the UPDATE
 * matches no row), which the ErrorHandler also answers with a 409.
 *
 * Bound to OrderService in config/common.php (ADR 003); inject this interface.
 */
interface OrderServiceInterface
{
    /** The most lines one order may have. */
    public const int MAX_LINES = 50;

    /**
     * A new draft for a customer, with its lines at the products' current prices.
     *
     * @param list<array{product_id: int, quantity: int}> $lines
     *
     * @throws ValidationException the customer or a product doesn't exist or is deleted
     */
    public function createDraft(int $customerId, array $lines): Order;

    /**
     * Changes a draft: its customer and, when $lines isn't null, all its lines.
     *
     * @param list<array{product_id: int, quantity: int}>|null $lines
     *
     * @throws ValidationException
     * @throws ConflictHttpException the order isn't a draft
     * @throws StaleObjectException
     */
    public function updateDraft(Order $order, int $version, ?int $customerId, ?array $lines): Order;

    /**
     * Draft → confirmed: freezes the prices and reserves the stock of every line, or of none.
     *
     * @throws ValidationException no lines, a deleted product, or not enough stock available
     * @throws ConflictHttpException the order isn't a draft
     * @throws StaleObjectException
     */
    public function confirm(Order $order, int $version): Order;

    /**
     * Confirmed → shipped: the reserved units leave the stock, each as a shipment movement.
     *
     * @throws ConflictHttpException the order isn't confirmed
     * @throws StaleObjectException
     */
    public function ship(Order $order, int $version): Order;

    /**
     * Draft or confirmed → cancelled: a confirmed order's reservations are released; what's on
     * hand doesn't change.
     *
     * @throws ConflictHttpException the order is shipped or already cancelled
     * @throws StaleObjectException
     */
    public function cancel(Order $order, int $version): Order;
}
