<?php

declare(strict_types=1);

namespace app\domain\orders\services;

use app\core\exceptions\ValidationException;
use app\core\helpers\DateHelper;
use app\domain\inventory\services\StockServiceInterface;
use app\domain\orders\enums\OrderStatus;
use app\domain\orders\models\Order;
use Override;
use yii\db\Connection;

/**
 * The transitions that move stock (OrderServiceInterface says what each does): each saves the
 * order, then has StockService reserve, ship or release its stock, in one transaction. A plain
 * class, built by config/common.php with the database and the stock service (ADR 006).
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
            // Freeze the prices the draft showed: the products' current ones. updateAttributes()
            // skips the line's events, which only a draft's lines go through.
            $quantities = [];
            foreach ($order->lines as $line) {
                $line->updateAttributes(['unit_price' => $line->product?->unit_price]);
                $quantities[$line->product_id] = $line->quantity;
            }
            $order->updateAttributes(['total' => $order->linesTotal()]);
            $this->stock->reserve($order->id, $quantities);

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
            $this->stock->ship($order->id);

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
                $this->stock->release($order->id);
            }

            return $order;
        });
    }
}
