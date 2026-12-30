<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\exceptions\ValidationException;
use app\core\rest\SearchModelInterface;
use Override;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The test items list: `q` searches the name, ignoring case; `active` filters. The tags
 * (`?expand=tags`) are loaded with the page.
 */
final class TestItemSearch extends Model implements SearchModelInterface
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

    #[Override]
    public function search(array $queryParameters): ActiveDataProvider
    {
        $this->load($queryParameters, '');
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        $testItemTableName = TestItem::tableName();
        $query = TestItem::find()->with('tags');
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['ilike', "$testItemTableName.name", $this->q]);
        }
        $query->andFilterWhere(["$testItemTableName.active" => $this->active === null || $this->active === '' ? null : (bool) $this->active]);

        return new ActiveDataProvider(['query' => $query]);
    }
}
