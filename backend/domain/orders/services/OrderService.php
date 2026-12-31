<?php

declare(strict_types=1);

namespace app\domain\orders\services;

use app\core\exceptions\ValidationException;
use app\core\helpers\DateHelper;
use app\domain\inventory\enums\StockMovementType;
use app\domain\inventory\models\StockReservation;
use app\domain\inventory\services\StockServiceInterface;
use app\domain\orders\enums\OrderStatus;
use app\domain\orders\models\Order;
use Override;
use Yii;
use yii\db\Connection;

/**
 * The transitions that move stock (OrderServiceInterface says what each does). A plain class,
 * built by config/common.php with the database and the stock service (ADR 006).
 */
final readonly class OrderService implements OrderServiceInterface
{
    public function __construct(
        private Connection $db,
        private StockServiceInterface $stock,
    ) {}

    #[Override]
    public function confirm(Order $order, int $version): Order
    {
        /** @var Order */
        return $this->db->transaction(function () use ($order, $version): Order {
            $order->setScenario(Order::SCENARIO_TRANSITION);
            $order->version = $version;
            $order->status = OrderStatus::Confirmed->value;
            $order->confirmed_at = DateHelper::now();
            if (!$order->save()) {
                throw new ValidationException($order->getErrors());
            }
            $lines = $order->lines;
            // Freeze the prices the draft showed: the products' current ones. updateAttributes()
            // skips the line's events, which only a draft's lines go through.
            foreach ($lines as $line) {
                $line->updateAttributes(['unit_price' => $line->product?->unit_price]);
            }
            $order->updateAttributes(['total' => $order->linesTotal()]);

            $balances = $this->stock->lockBalances(array_column($lines, 'product_id'));
            $shortages = [];
            foreach ($lines as $line) {
                $balance = $balances[$line->product_id];
                if ($balance->getAvailable() < $line->quantity) {
                    $shortages[] = Yii::t('app/error', '{sku}: {available} available, {quantity} ordered.', [
                        'sku' => $line->product?->sku,
                        'available' => $balance->getAvailable(),
                        'quantity' => $line->quantity,
                    ]);
                }
            }
            if ($shortages !== []) {
                throw new ValidationException(['lines' => [Yii::t('app/error', 'Not enough stock to confirm this order.'), ...$shortages]]);
            }
            foreach ($lines as $line) {
                $reservation = new StockReservation(['order_id' => $order->id, 'product_id' => $line->product_id, 'quantity' => $line->quantity]);
                if (!$reservation->save()) {
                    throw new ValidationException($reservation->getErrors());
                }
                $balance = $balances[$line->product_id];
                $balance->reserved += $line->quantity;
                if (!$balance->save()) {
                    throw new ValidationException($balance->getErrors());
                }
            }

            return $order;
        });
    }

    #[Override]
    public function ship(Order $order, int $version): Order
    {
        /** @var Order */
        return $this->db->transaction(function () use ($order, $version): Order {
            $order->setScenario(Order::SCENARIO_TRANSITION);
            $order->version = $version;
            $order->status = OrderStatus::Shipped->value;
            $order->shipped_at = DateHelper::now();
            if (!$order->save()) {
                throw new ValidationException($order->getErrors());
            }
            $reservations = $order->reservations;
            $balances = $this->stock->lockBalances(array_column($reservations, 'product_id'));
            foreach ($reservations as $reservation) {
                $balance = $balances[$reservation->product_id];
                $balance->reserved -= $reservation->quantity;
                // Saves the reservation's release with the movement.
                $this->stock->move($balance, StockMovementType::Shipment, -$reservation->quantity, null, ['order', $order->id]);
                $reservation->delete();
            }

            return $order;
        });
    }

    #[Override]
    public function cancel(Order $order, int $version): Order
    {
        $wasConfirmed = $order->orderStatus === OrderStatus::Confirmed;

        /** @var Order */
        return $this->db->transaction(function () use ($order, $version, $wasConfirmed): Order {
            $order->setScenario(Order::SCENARIO_TRANSITION);
            $order->version = $version;
            $order->status = OrderStatus::Cancelled->value;
            $order->cancelled_at = DateHelper::now();
            if (!$order->save()) {
                throw new ValidationException($order->getErrors());
            }
            if ($wasConfirmed) {
                $reservations = $order->reservations;
                $balances = $this->stock->lockBalances(array_column($reservations, 'product_id'));
                foreach ($reservations as $reservation) {
                    $balance = $balances[$reservation->product_id];
                    $balance->reserved -= $reservation->quantity;
                    if (!$balance->save()) {
                        throw new ValidationException($balance->getErrors());
                    }
                    $reservation->delete();
                }
            }

            return $order;
        });
    }
}
