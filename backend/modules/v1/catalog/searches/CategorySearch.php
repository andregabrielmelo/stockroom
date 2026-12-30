<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\searches;

use app\core\base\SearchModel;
use app\domain\catalog\models\Category;
use Override;
use yii\db\ActiveQuery;

/**
 * The categories list: `q` searches the name, ignoring case. Deleted categories are left out;
 * `deleted=true` lists only them (`true` or `false`, anything else is a 422).
 *
 * @extends SearchModel<Category>
 */
final class CategorySearch extends SearchModel
{
    public mixed $deleted = null;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['deleted'], 'boolean', 'trueValue' => 'true', 'falseValue' => 'false', 'strict' => true],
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
        // Deleted rows only when asked for: `deleted=true`.
        if ($this->deleted === 'true') {
            $query->deleted();
        } else {
            $query->notDeleted();
        }

        return $query;
    }
}
