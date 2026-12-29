<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\searches;

use app\core\base\SearchModel;
use app\core\models\Category;
use Override;

/**
 * The categories list: `q` searches the name; `deleted=true` lists the deleted ones instead.
 *
 * @extends SearchModel<Category>
 */
final class CategorySearch extends SearchModel
{
    #[Override]
    protected bool $deletedFilter = true;

    public function modelClass(): string
    {
        return Category::class;
    }

    protected function searchColumns(): array
    {
        return ['name'];
    }
}
