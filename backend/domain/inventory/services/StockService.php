<?php

declare(strict_types=1);

namespace app\domain\inventory\services;

use app\core\exceptions\ValidationException;
use app\domain\catalog\models\Product;
use app\domain\inventory\enums\StockMovementType;
use app\domain\inventory\models\StockBalance;
use app\domain\inventory\models\StockMovement;
use LogicException;
use Override;
use Yii;
use yii\db\Connection;

/**
 * The stock ledger (StockServiceInterface says what each method does). A plain class, built by
 * config/common.php with the database (ADR 006).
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
    public function lockBalances(array $productIds): array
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

    #[Override]
    public function move(
        StockBalance $balance,
        StockMovementType $type,
        int $delta,
        ?string $note,
        ?array $reference = null,
    ): StockMovement {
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
        $balance->save(false);

        return $movement;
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
