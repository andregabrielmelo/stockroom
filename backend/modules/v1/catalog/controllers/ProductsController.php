<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\controllers;

use app\core\models\Product;
use app\core\rest\ActiveController;
use app\modules\v1\catalog\searches\ProductSearch;
use Override;

/**
 * Products: /api/products and /api/products/{id}, behind products:read and products:write, with
 * each product's stock (`on_hand`, `reserved`, `available`, `low_stock`) and `?expand=category`.
 * DELETE soft-deletes (stock movements and orders keep it), POST /api/products/{id}/restore brings
 * it back, and `?deleted=true` lists the deleted ones.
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
}
