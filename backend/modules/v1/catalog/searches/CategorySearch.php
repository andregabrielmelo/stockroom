<?php

declare(strict_types=1);

namespace app\modules\v1\catalog\searches;

use app\core\exceptions\ValidationException;
use app\domain\catalog\Category;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The categories list: `q` searches the name, ignoring case; `archived` (true or false) filters.
 */
final class CategorySearch extends Model
{
    public mixed $q = null;
    public mixed $archived = null;

    public function rules(): array
    {
        return [
            [['q'], 'trim'],
            [['q'], 'string', 'max' => 200],
            [['archived'], 'in', 'range' => ['true', 'false', '1', '0']],
        ];
    }

    /**
     * @param array<array-key, mixed> $params the request's query parameters
     *
     * @throws ValidationException
     */
    public function search(array $params): ActiveDataProvider
    {
        $this->load($params, '');
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        $categories = Category::tableName();
        $query = Category::find();
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['ilike', "$categories.name", $this->q]);
        }
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere(["$categories.archived" => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }

        return new ActiveDataProvider(['query' => $query]);
    }
}
