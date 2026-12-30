<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\catalog\Category;
use Override;
use yii\data\ActiveDataProvider;

/**
 * The categories list: `q` searches the name; `archived` (true or false) filters.
 *
 * @extends SearchModel<Category>
 */
final class CategorySearch extends SearchModel
{
    public mixed $archived = null;

    public function modelClass(): string
    {
        return Category::class;
    }

    public function rules(): array
    {
        return [...parent::rules(), [['archived'], 'in', 'range' => ['true', 'false', '1', '0']]];
    }

    #[Override]
    public function search(array $params): ActiveDataProvider
    {
        $dataProvider = parent::search($params);
        /** @var ActiveQuery<Category> $query */
        $query = $dataProvider->query;
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere([Category::tableName() . '.archived' => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }

        return $dataProvider;
    }

    protected function searchColumns(): array
    {
        return ['name'];
    }
}
