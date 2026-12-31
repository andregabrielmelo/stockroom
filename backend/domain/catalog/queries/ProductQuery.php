<?php

declare(strict_types=1);

namespace app\domain\catalog\queries;

use app\core\behaviors\SoftDeleteQueryBehavior;
use app\domain\catalog\models\Product;
use app\domain\inventory\models\StockBalance;
use Override;
use yii\db\ActiveQuery;
use yii\db\Expression;

/**
 * Product::find()'s query, with SoftDeleteQueryBehavior's scopes: Product::find()->notDeleted() for
 * the products that aren't deleted, deleted() for only the deleted ones; and lowStock(), for the
 * products under their minimum stock.
 *
 * @template T of Product = Product
 * @extends ActiveQuery<T>
 *
 * @method $this notDeleted() products that aren't deleted (SoftDeleteQueryBehavior)
 * @method $this deleted() only deleted products (SoftDeleteQueryBehavior)
 */
final class ProductQuery extends ActiveQuery
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        return [SoftDeleteQueryBehavior::NAME => SoftDeleteQueryBehavior::class];
    }

    /**
     * Products whose available stock (on hand minus reserved) is under their minimum; with false,
     * the others. Product::isLowStock() is the same rule for a product already loaded: change both
     * together. Joins the stock balance, which every product has. Columns are qualified with the
     * query's alias: call alias() first.
     *
     * @return $this
     */
    public function lowStock(bool $isLow = true): static
    {
        $product = array_key_first($this->getTablesUsedInFrom());
        $balance = StockBalance::tableName();
        $low = new Expression("$balance.on_hand - $balance.reserved < $product.min_stock");

        return $this->innerJoinWith('balance', false)->andWhere($isLow ? $low : ['not', $low]);
    }
}
