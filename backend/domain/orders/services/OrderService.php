<?php

declare(strict_types=1);

namespace app\domain\orders\services;

use app\core\exceptions\ValidationException;
use app\domain\catalog\models\Product;
use app\domain\inventory\enums\StockMovementType;
use app\domain\inventory\models\StockReservation;
use app\domain\inventory\services\StockServiceInterface;
use app\domain\orders\enums\OrderStatus;
use app\domain\orders\models\Customer;
use app\domain\orders\models\Order;
use app\domain\orders\models\OrderLine;
use LogicException;
use Override;
use Yii;
use yii\db\Connection;
use yii\db\Expression;
use yii\db\StaleObjectException;
use yii\web\ConflictHttpException;

/**
 * Orders (OrderServiceInterface says what each method does). A plain class, built by
 * config/common.php with the database and the stock service (ADR 003).
 */
final readonly class OrderService implements OrderServiceInterface
{
    public function __construct(
        private Connection $db,
        private StockServiceInterface $stock,
    ) {}

    #[Override]
    public function createDraft(int $customerId, array $lines): Order
    {
        /** @var Order */
        return $this->db->transaction(function () use ($customerId, $lines): Order {
            $this->requireCustomer($customerId);
            $order = new Order(['customer_id' => $customerId, 'status' => OrderStatus::Draft->value]);
            if (!$order->save(false)) {
                throw new LogicException('The order was not saved.');
            }
            $this->replaceLines($order, $lines);

            return $this->reloaded($order);
        });
    }

    #[Override]
    public function updateDraft(Order $order, int $version, ?int $customerId, ?array $lines): Order
    {
        $this->requireVersion($order, $version);
        $this->requireTransition($order, OrderStatus::Draft);

        /** @var Order */
        return $this->db->transaction(function () use ($order, $customerId, $lines): Order {
            if ($customerId !== null && $customerId !== $order->customer_id) {
                $this->requireCustomer($customerId);
                $order->customer_id = $customerId;
            }
            // Always an UPDATE, so the version moves even when only the lines change.
            $order->markAttributeDirty('updated_at');
            $order->save(false);
            if ($lines !== null) {
                $this->replaceLines($order, $lines);
            }

            return $this->reloaded($order);
        });
    }

    #[Override]
    public function confirm(Order $order, int $version): Order
    {
        $this->requireVersion($order, $version);
        $this->requireTransition($order, OrderStatus::Confirmed);

        /** @var Order */
        return $this->db->transaction(function () use ($order): Order {
            $this->move($order, OrderStatus::Confirmed, 'confirmed_at');
            $lines = $order->lines;
            if ($lines === []) {
                throw new ValidationException(['lines' => [Yii::t('app/error', 'Add at least one line before confirming the order.')]]);
            }
            // Freeze the prices the draft showed: the products' current ones.
            $products = $this->activeProducts(array_column($lines, 'product_id'));
            foreach ($lines as $line) {
                $line->unit_price = $products[$line->product_id]->unit_price;
                $line->save(false);
            }
            $this->refreshTotal($order);

            $balances = $this->stock->lockBalances(array_column($lines, 'product_id'));
            $shortages = [];
            foreach ($lines as $line) {
                $balance = $balances[$line->product_id];
                if ($balance->getAvailable() < $line->quantity) {
                    $shortages[] = Yii::t('app/error', '{sku}: {available} available, {quantity} ordered.', [
                        'sku' => $products[$line->product_id]->sku,
                        'available' => $balance->getAvailable(),
                        'quantity' => $line->quantity,
                    ]);
                }
            }
            if ($shortages !== []) {
                throw new ValidationException(['lines' => [Yii::t('app/error', 'Not enough stock to confirm this order.'), ...$shortages]]);
            }
            foreach ($lines as $line) {
                new StockReservation(['order_id' => $order->id, 'product_id' => $line->product_id, 'quantity' => $line->quantity])->save(false);
                $balance = $balances[$line->product_id];
                $balance->reserved += $line->quantity;
                $balance->save(false);
            }
            $this->log('Order confirmed', $order);

            return $this->reloaded($order);
        });
    }

    #[Override]
    public function ship(Order $order, int $version): Order
    {
        $this->requireVersion($order, $version);
        $this->requireTransition($order, OrderStatus::Shipped);

        /** @var Order */
        return $this->db->transaction(function () use ($order): Order {
            $this->move($order, OrderStatus::Shipped, 'shipped_at');
            $reservations = $this->reservations($order);
            $balances = $this->stock->lockBalances(array_column($reservations, 'product_id'));
            foreach ($reservations as $reservation) {
                $balance = $balances[$reservation->product_id];
                $balance->reserved -= $reservation->quantity;
                // Saves the reservation's release with the movement.
                $this->stock->move($balance, StockMovementType::Shipment, -$reservation->quantity, null, ['order', $order->id]);
            }
            $this->deleteReservations($order);
            $this->log('Order shipped', $order);

            return $this->reloaded($order);
        });
    }

    #[Override]
    public function cancel(Order $order, int $version): Order
    {
        $this->requireVersion($order, $version);
        $this->requireTransition($order, OrderStatus::Cancelled);
        $wasConfirmed = $order->orderStatus === OrderStatus::Confirmed;

        /** @var Order */
        return $this->db->transaction(function () use ($order, $wasConfirmed): Order {
            $this->move($order, OrderStatus::Cancelled, 'cancelled_at');
            if ($wasConfirmed) {
                $reservations = $this->reservations($order);
                $balances = $this->stock->lockBalances(array_column($reservations, 'product_id'));
                foreach ($reservations as $reservation) {
                    $balance = $balances[$reservation->product_id];
                    $balance->reserved -= $reservation->quantity;
                    $balance->save(false);
                }
                $this->deleteReservations($order);
            }
            $this->log('Order cancelled', $order);

            return $this->reloaded($order);
        });
    }

    /**
     * @throws ConflictHttpException the client read an older version
     */
    private function requireVersion(Order $order, int $version): void
    {
        if ($order->version !== $version) {
            throw new ConflictHttpException(Yii::t('app/error', 'Someone else changed this item. Reload it and try again.'));
        }
    }

    /**
     * @throws ConflictHttpException
     */
    private function requireTransition(Order $order, OrderStatus $to): void
    {
        $from = $order->orderStatus;
        if (in_array($from, $to->reachableFrom(), true)) {
            return;
        }
        $status = ['status' => $from->label()];

        throw new ConflictHttpException(match ($to) {
            OrderStatus::Draft => Yii::t('app/error', 'Only draft orders can be changed; this one is {status}.', $status),
            OrderStatus::Confirmed => Yii::t('app/error', 'Only draft orders can be confirmed; this one is {status}.', $status),
            OrderStatus::Shipped => Yii::t('app/error', 'Only confirmed orders can be shipped; this one is {status}.', $status),
            OrderStatus::Cancelled => Yii::t('app/error', 'Only draft and confirmed orders can be cancelled; this one is {status}.', $status),
        });
    }

    /**
     * Moves the order to $to and stamps $dateColumn. save() updates `WHERE id = ? AND version = ?`:
     * if another request changed the order since it was read, nothing is updated and Yii throws
     * StaleObjectException, so the status checked above is the status being left.
     *
     * @throws StaleObjectException
     */
    private function move(Order $order, OrderStatus $to, string $dateColumn): void
    {
        $order->status = $to->value;
        $order->setAttribute($dateColumn, new Expression('now()'));
        $order->save(false);
    }

    /**
     * @throws ValidationException
     */
    private function requireCustomer(int $customerId): void
    {
        $exists = Customer::find()->notDeleted()->andWhere([Customer::tableName() . '.id' => $customerId])->exists();
        if (!$exists) {
            throw new ValidationException(['customer_id' => [Yii::t('app/error', 'Choose a customer that exists and isn\'t deleted.')]]);
        }
    }

    /**
     * The products, by id; any missing or deleted is a 422 on `lines`.
     *
     * @param array<int> $productIds
     *
     * @return array<int, Product>
     *
     * @throws ValidationException
     */
    private function activeProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        /** @var array<int, Product> $products */
        $products = Product::find()
            ->notDeleted()
            ->andWhere([Product::tableName() . '.id' => $productIds])
            ->indexBy('id')
            ->all();
        $missing = array_diff($productIds, array_keys($products));
        if ($missing !== []) {
            throw new ValidationException(['lines' => [Yii::t('app/error', 'Every line needs a product that exists and isn\'t deleted.')]]);
        }

        return $products;
    }

    /**
     * Replaces a draft's lines, at the products' current prices, and its total.
     *
     * @param list<array{product_id: int, quantity: int}> $lines
     *
     * @throws ValidationException
     */
    private function replaceLines(Order $order, array $lines): void
    {
        $products = $this->activeProducts(array_column($lines, 'product_id'));
        OrderLine::deleteAll(['order_id' => $order->id, 'workspace_id' => $order->workspace_id]);
        foreach ($lines as $line) {
            new OrderLine([
                'order_id' => $order->id,
                'product_id' => $line['product_id'],
                'quantity' => $line['quantity'],
                'unit_price' => $products[$line['product_id']]->unit_price,
            ])->save(false);
        }
        $this->refreshTotal($order);
    }

    /**
     * The sum of the lines, summed by PostgreSQL: numeric, so exact.
     */
    private function refreshTotal(Order $order): void
    {
        $this->db->createCommand(
            'UPDATE {{%order}} SET total = (SELECT coalesce(sum(quantity * unit_price), 0) FROM {{%order_line}} WHERE order_id = :id) WHERE id = :id AND workspace_id = :workspace',
            [':id' => $order->id, ':workspace' => $order->workspace_id],
        )->execute();
    }

    /**
     * @return list<StockReservation>
     */
    private function reservations(Order $order): array
    {
        /** @var list<StockReservation> */
        return StockReservation::find()
            ->andWhere([StockReservation::tableName() . '.order_id' => $order->id])
            ->orderBy([StockReservation::tableName() . '.product_id' => SORT_ASC])
            ->all();
    }

    private function deleteReservations(Order $order): void
    {
        StockReservation::deleteAll(['order_id' => $order->id, 'workspace_id' => $order->workspace_id]);
    }

    private function reloaded(Order $order): Order
    {
        return Order::find()->with(['customer', 'lines.product.balance'])->andWhere([Order::tableName() . '.id' => $order->id])->one()
            ?? throw new LogicException("Order $order->id disappeared.");
    }

    private function log(string $message, Order $order): void
    {
        Yii::info([
            'message' => $message,
            'order_id' => $order->id,
            'total' => $order->total,
            'workspace_id' => $order->workspace_id,
        ], 'business');
    }
}
