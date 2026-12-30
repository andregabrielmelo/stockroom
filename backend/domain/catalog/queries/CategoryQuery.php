<?php

declare(strict_types=1);

namespace app\domain\catalog\queries;

use app\core\behaviors\SoftDeleteQueryBehavior;
use app\domain\catalog\models\Category;
use Override;
use yii\db\ActiveQuery;

/**
 * Category::find()'s query, with SoftDeleteQueryBehavior's scopes: Category::find()->notDeleted() for
 * the categories that aren't deleted, deleted() for only the deleted ones.
 *
 * @template T of Category = Category
 * @extends ActiveQuery<T>
 *
 * @method $this notDeleted() categories that aren't deleted (SoftDeleteQueryBehavior)
 * @method $this deleted() only deleted categories (SoftDeleteQueryBehavior)
 */
final class CategoryQuery extends ActiveQuery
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
