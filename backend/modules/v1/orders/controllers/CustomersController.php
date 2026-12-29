<?php

declare(strict_types=1);

namespace app\modules\v1\orders\controllers;

use app\core\models\Customer;
use app\core\rest\ActiveController;
use app\modules\v1\orders\searches\CustomerSearch;
use Override;

/**
 * Customers: /api/customers and /api/customers/{id}, behind customers:read and customers:write.
 * DELETE soft-deletes (their orders keep them), POST /api/customers/{id}/restore brings them back,
 * and `?deleted=true` lists the deleted ones.
 *
 * @extends ActiveController<Customer>
 */
final class CustomersController extends ActiveController
{
    #[Override]
    public string $modelClass = Customer::class;
    #[Override]
    public ?string $searchModelClass = CustomerSearch::class;
    #[Override]
    public ?string $resource = 'customers';
    #[Override]
    public array $defaultOrder = ['name' => SORT_ASC];
}
