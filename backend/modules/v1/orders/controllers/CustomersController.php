<?php

declare(strict_types=1);

namespace app\modules\v1\orders\controllers;

use app\core\rest\ActiveController;
use app\domain\orders\Customer;
use app\modules\v1\orders\searches\CustomerSearch;
use Override;

/**
 * Customers: /api/v1/customers and /api/v1/customers/{id}, behind customers:read and customers:write.
 * There is no delete: orders point at customers, so they're archived (`archived: true`) instead.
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

    /**
     * @return array<string, array<string, mixed>>
     */
    #[Override]
    public function actions(): array
    {
        $actions = parent::actions();
        unset($actions['delete']);

        return $actions;
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    protected function getPermissionActions(): array
    {
        return ['read' => ['index', 'view'], 'write' => ['create', 'update']];
    }
}
