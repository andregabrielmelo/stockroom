<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\controllers;

use app\core\rest\ActiveController;
use app\domain\catalog\Category;
use app\modules\v1\catalog\searches\CategorySearch;
use Override;

/**
 * Categories: /api/v1/categories and /api/v1/categories/{id}, behind categories:read and
 * categories:write. There is no delete: products point at categories, so they're archived
 * (`archived: true`) instead.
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
