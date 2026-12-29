<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\controllers;

use app\core\models\Category;
use app\core\rest\ActiveController;
use app\modules\v1\catalog\searches\CategorySearch;
use Override;

/**
 * Categories: /api/categories and /api/categories/{id}, behind categories:read and
 * categories:write. DELETE soft-deletes (its products keep it), POST /api/categories/{id}/restore
 * brings it back, and `?deleted=true` lists the deleted ones.
 *
 * @extends ActiveController<Category>
 */
final class CategoriesController extends ActiveController
{
    #[Override]
    public string $modelClass = Category::class;
    #[Override]
    public ?string $searchModelClass = CategorySearch::class;
    #[Override]
    public ?string $resource = 'categories';
    #[Override]
    public array $defaultOrder = ['name' => SORT_ASC];
}
