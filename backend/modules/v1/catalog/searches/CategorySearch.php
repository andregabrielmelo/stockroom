<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\catalog\Category;
use Override;

/**
 * The categories list: `q` searches the name, ignoring case; `archived` (true or false) filters.
 *
 * @extends SearchModel<Category>
 */
final class CategorySearch extends SearchModel
{
    public mixed $archived = null;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['archived'], 'in', 'range' => ['true', 'false', '1', '0']],
        ];
    }

    #[Override]
    protected function query(): ActiveQuery
    {
        $categoryTableName = Category::tableName();
        $query = Category::find();
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['ilike', "$categoryTableName.name", $this->q]);
        }
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere(["$categoryTableName.archived" => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }

        return $query;
    }
}
