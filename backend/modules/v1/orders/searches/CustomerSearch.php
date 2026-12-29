<?php

declare(strict_types=1);

namespace app\modules\v1\orders\searches;

use app\core\base\SearchModel;
use app\core\models\Customer;
use Override;

/**
 * The customers list: `q` searches the name, email and document; `deleted=true` lists the
 * deleted ones instead.
 *
 * @extends SearchModel<Customer>
 */
final class CustomerSearch extends SearchModel
{
    #[Override]
    protected bool $deletedFilter = true;

    public function modelClass(): string
    {
        return Customer::class;
    }

    protected function searchColumns(): array
    {
        return ['name', 'email', 'document'];
    }
}
