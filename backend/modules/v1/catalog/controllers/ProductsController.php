<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\controllers;

use app\core\rest\ActiveController;
use app\domain\catalog\Product;
use app\modules\v1\catalog\searches\ProductSearch;
use Override;

/**
 * Products: /api/v1/products and /api/v1/products/{id}, behind products:read and products:write, with
 * each product's stock (`on_hand`, `reserved`, `available`, `low_stock`) and `?expand=category`.
 * There is no delete: stock movements and orders point at products, so they're archived
 * (`archived: true`) instead.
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
    public ?string $resource = 'products';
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
