<?php

declare(strict_types=1);

namespace app\domain\orders;

use app\core\behaviors\SoftDeleteQueryBehavior;
use app\core\db\ActiveQuery;
use Override;

/**
 * Customer::find()'s query, with SoftDeleteQueryBehavior's scopes: Customer::find()->notDeleted() for
 * the customers that aren't deleted, deleted() for only the deleted ones.
 *
 * @template T of Customer = Customer
 * @extends ActiveQuery<T>
 *
 * @method $this notDeleted() customers that aren't deleted (SoftDeleteQueryBehavior)
 * @method $this deleted() only deleted customers (SoftDeleteQueryBehavior)
 */
final class CustomerQuery extends ActiveQuery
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
