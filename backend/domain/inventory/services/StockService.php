<?php

declare(strict_types=1);

namespace app\domain\inventory\services;

use app\core\exceptions\ValidationException;
use app\domain\catalog\models\Product;
use app\domain\inventory\enums\StockMovementType;
use app\domain\inventory\models\StockBalance;
use app\domain\inventory\models\StockMovement;
use app\domain\inventory\models\StockReservation;
use LogicException;
use Override;
use Yii;
use yii\db\Connection;

/**
 * The stock ledger and the reservations (StockServiceInterface says what each method does). A
 * plain class, built by config/common.php with the database (ADR 006).
 */
final readonly class StockService implements StockServiceInterface
{
    public function __construct(
        private Connection $db,
    ) {}

    #[Override]
    public function receive(int $productId, int $quantity, ?string $note): StockMovement
    {
        return $this->record(StockMovementType::Receipt, $productId, $quantity, $note);
    }

    #[Override]
    public function adjust(int $productId, int $delta, string $note): StockMovement
    {
        return $this->record(StockMovementType::Adjustment, $productId, $delta, $note);
    }

    #[Override]
    public function reserve(int $orderId, array $quantities): void
    {
        $balances = $this->lockBalances(array_keys($quantities));
        $short = array_filter(
            $quantities,
            static fn(int $quantity, int $productId): bool => $balances[$productId]->getAvailable() < $quantity,
            ARRAY_FILTER_USE_BOTH,
        );
        if ($short !== []) {
            $skus = Product::find()
                ->select(['sku', 'id'])
                ->andWhere([Product::tableName() . '.id' => array_keys($short)])
                ->indexBy('id')
                ->column();
            $shortages = [];
            foreach ($short as $productId => $quantity) {
                $shortages[] = Yii::t('app/error', '{sku}: {available} available, {quantity} ordered.', [
                    'sku' => $skus[$productId] ?? $productId,
                    'available' => $balances[$productId]->getAvailable(),
                    'quantity' => $quantity,
                ]);
            }

            throw new ValidationException(['lines' => [Yii::t('app/error', 'Not enough stock to confirm this order.'), ...$shortages]]);
        }

        foreach ($quantities as $productId => $quantity) {
            $reservation = new StockReservation(['order_id' => $orderId, 'product_id' => $productId, 'quantity' => $quantity]);
            if (!$reservation->save(false)) {
                throw new LogicException('The stock reservation was not saved.');
            }
            $balance = $balances[$productId];
            $balance->reserved += $quantity;
            $this->saveBalance($balance);
        }
    }

    #[Override]
    public function release(int $orderId): void
    {
        $this->releaseReservations($orderId, shipped: false);
    }

    #[Override]
    public function ship(int $orderId): void
    {
        $this->releaseReservations($orderId, shipped: true);
    }

    /**
     * Deletes an order's reservations and lowers `reserved` by each; when $shipped, the units also
     * leave on hand, each product as a shipment movement referencing the order.
     */
    private function releaseReservations(int $orderId, bool $shipped): void
    {
        $reservations = StockReservation::find()
            ->andWhere([StockReservation::tableName() . '.order_id' => $orderId])
            ->orderBy([StockReservation::tableName() . '.product_id' => SORT_ASC])
            ->all();
        $balances = $this->lockBalances(array_column($reservations, 'product_id'));
        foreach ($reservations as $reservation) {
            $balance = $balances[$reservation->product_id];
            $balance->reserved -= $reservation->quantity;
            if ($shipped) {
                // move() saves the balance, the release above with it.
                $this->move($balance, StockMovementType::Shipment, -$reservation->quantity, null, ['order', $orderId]);
            } else {
                $this->saveBalance($balance);
            }
            if ($reservation->delete() === false) {
                throw new LogicException('The stock reservation was not deleted.');
            }
        }
    }

    /**
     * Locks the products' balances (SELECT ... FOR UPDATE) in ascending product id, so two
     * transactions that lock overlapping products wait for each other instead of deadlocking.
     *
     * @param list<int> $productIds
     *
     * @return array<int, StockBalance> by product id
     *
     * @throws LogicException outside a transaction, or for a product without a balance
     */
    private function lockBalances(array $productIds): array
    {
        if ($this->db->getTransaction() === null) {
            throw new LogicException('Lock stock balances inside a transaction.');
        }
        if ($productIds === []) {
            return [];
        }
        // PostgreSQL takes FOR UPDATE locks in ORDER BY order. Yii 2's Query has no locking
        // clause, so the SQL gets it appended.
        $query = StockBalance::find()
            ->andWhere([StockBalance::tableName() . '.product_id' => $productIds])
            ->orderBy([StockBalance::tableName() . '.product_id' => SORT_ASC]);
        [$sql, $params] = $this->db->getQueryBuilder()->build($query);
        $balances = [];
        foreach (StockBalance::findBySql("$sql FOR UPDATE", $params)->all() as $balance) {
            $balances[$balance->product_id] = $balance;
        }
        $missing = array_unique(array_diff($productIds, array_keys($balances)));
        if ($missing !== []) {
            throw new LogicException('No stock balance for product ' . implode(', ', $missing) . '.');
        }

        return $balances;
    }

    /**
     * Records a movement and applies it to a balance lockBalances() locked, saving the balance
     * with any other change made to it.
     *
     * @param array{string, int}|null $reference what caused it: [type, id]
     *
     * @throws ValidationException the stock would go under what's reserved
     */
    private function move(StockBalance $balance, StockMovementType $type, int $delta, ?string $note, ?array $reference = null): StockMovement
    {
        $onHand = $balance->on_hand + $delta;
        if ($onHand < $balance->reserved) {
            throw new ValidationException(['quantity_delta' => [Yii::t('app/error', 'Only {available} can be removed: {reserved} of the {onHand} on hand are reserved for confirmed orders.', [
                'available' => $balance->getAvailable(),
                'reserved' => $balance->reserved,
                'onHand' => $balance->on_hand,
            ])]]);
        }
        $movement = new StockMovement([
            'product_id' => $balance->product_id,
            'type' => $type->value,
            'quantity_delta' => $delta,
            'note' => $note,
            'reference_type' => $reference[0] ?? null,
            'reference_id' => $reference[1] ?? null,
        ]);
        if (!$movement->save(false)) {
            throw new LogicException('The stock movement was not saved.');
        }
        $balance->on_hand = $onHand;
        $this->saveBalance($balance);

        return $movement;
    }

    private function saveBalance(StockBalance $balance): void
    {
        if (!$balance->save(false)) {
            throw new LogicException('The stock balance was not saved.');
        }
    }

    /**
     * @throws ValidationException
     */
    private function record(StockMovementType $type, int $productId, int $delta, ?string $note): StockMovement
    {
        /** @var StockMovement */
        return $this->db->transaction(function () use ($type, $productId, $delta, $note): StockMovement {
            $product = Product::find()->notDeleted()->andWhere([Product::tableName() . '.id' => $productId])->exists();
            if (!$product) {
                throw new ValidationException(['product_id' => [Yii::t('app/error', 'Choose a product that exists and isn\'t deleted.')]]);
            }
            $balance = $this->lockBalances([$productId])[$productId];

            return $this->move($balance, $type, $delta, $note);
        });
    }
}
