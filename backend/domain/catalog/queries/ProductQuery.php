<?php

declare(strict_types=1);

namespace app\domain\catalog\queries;

use app\core\behaviors\SoftDeleteQueryBehavior;
use app\domain\catalog\models\Product;
use Override;
use yii\db\ActiveQuery;

/**
 * Product::find()'s query, with SoftDeleteQueryBehavior's scopes: Product::find()->notDeleted() for
 * the products that aren't deleted, deleted() for only the deleted ones.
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
}
