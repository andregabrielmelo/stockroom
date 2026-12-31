<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\controllers;

use app\core\rest\ActiveController;
use app\core\rest\RestoreAction;
use app\domain\catalog\models\Product;
use app\domain\users\enums\PermissionResource;
use app\modules\v1\catalog\searches\ProductSearch;
use BackedEnum;
use Override;

/**
 * Products: /api/v1/products and /api/v1/products/{id}, behind products:read and products:write, with
 * each product's stock (`on_hand`, `reserved`, `available`, `low_stock`) and `?expand=category`.
 * DELETE soft-deletes one (stock movements and orders point at it) and POST
 * /api/v1/products/{id}/restore, behind products:restore, brings it back. A deleted product is
 * still found by id; lists take `deleted` (ProductSearch).
 *
 * @extends ActiveController<Product>
 */
final class ProductsController extends ActiveController
{
    #[Override]
    public string $modelClass = Product::class;
    #[Override]
    public ?string $searchModelClass = ProductSearch::class;
    #[Override]
    public ?BackedEnum $resource = PermissionResource::Products;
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
