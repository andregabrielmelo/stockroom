<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\exceptions\ValidationException;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The test items list: `q` searches the name, ignoring case; `active` filters. The tags
 * (`?expand=tags`) are loaded with the page.
 */
final class TestItemSearch extends Model
{
    public mixed $q = null;
    public mixed $active = null;

    public function rules(): array
    {
        return [
            [['q'], 'trim'],
            [['q'], 'string', 'max' => 200],
            [['active'], 'boolean'],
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

        $items = TestItem::tableName();
        $query = TestItem::find()->with('tags');
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['ilike', "$items.name", $this->q]);
        }
        $query->andFilterWhere(["$items.active" => $this->active === null || $this->active === '' ? null : (bool) $this->active]);

        return new ActiveDataProvider(['query' => $query]);
    }
}
