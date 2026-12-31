<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\controllers;

use app\core\rest\ActiveController;
use app\core\rest\RestoreAction;
use app\domain\catalog\models\Category;
use app\domain\users\enums\PermissionResource;
use app\modules\v1\catalog\searches\CategorySearch;
use BackedEnum;
use Override;

/**
 * Categories: /api/v1/categories and /api/v1/categories/{id}, behind categories:read and
 * categories:write. DELETE soft-deletes one (products point at it) and POST
 * /api/v1/categories/{id}/restore, behind categories:restore, brings it back. A deleted category
 * is still found by id; lists take `deleted` (CategorySearch).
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
    public ?BackedEnum $resource = PermissionResource::Categories;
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
