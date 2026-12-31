<?php

declare(strict_types=1);

namespace app\modules\v1\orders\controllers;

use app\core\rest\ActiveController;
use app\core\rest\RestoreAction;
use app\domain\orders\models\Customer;
use app\domain\users\enums\PermissionResource;
use app\modules\v1\orders\searches\CustomerSearch;
use BackedEnum;
use Override;

/**
 * Customers: /api/v1/customers and /api/v1/customers/{id}, behind customers:read and customers:write.
 * DELETE soft-deletes one (orders point at it) and POST /api/v1/customers/{id}/restore, behind
 * customers:restore, brings it back. A deleted customer is still found by id; lists take
 * `deleted` (CustomerSearch).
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
    public ?BackedEnum $resource = PermissionResource::Customers;
    #[Override]
    public array $defaultOrder = ['name' => SORT_ASC];

    /**
     * @return array<string, array<string, mixed>>
     */
    #[Override]
    public function actions(): array
    {
        return [
            ...parent::actions(),
            RestoreAction::NAME => [
                'class' => RestoreAction::class,
                'modelClass' => $this->modelClass,
                'findModel' => $this->findModel(...),
                'checkAccess' => $this->checkAccess(...),
            ],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    protected function getPermissionActions(): array
    {
        return ['read' => ['index', 'view'], 'write' => ['create', 'update', 'delete'], 'restore' => [RestoreAction::NAME]];
    }
}
