<?php

declare(strict_types=1);

namespace app\modules\v1\orders\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\orders\Customer;
use Override;
use yii\data\ActiveDataProvider;

/**
 * The customers list: `q` searches the name, email and document; `archived` (true or false)
 * filters.
 *
 * @extends SearchModel<Customer>
 */
final class CustomerSearch extends SearchModel
{
    public mixed $archived = null;

    public function modelClass(): string
    {
        return Customer::class;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['archived'], 'in', 'range' => ['true', 'false', '1', '0']],
        ];
    }

    #[Override]
    public function search(array $params): ActiveDataProvider
    {
        $dataProvider = parent::search($params);
        /** @var ActiveQuery<Customer> $query */
        $query = $dataProvider->query;
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere([Customer::tableName() . '.archived' => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }

        return $dataProvider;
    }

    protected function searchColumns(): array
    {
        return ['name', 'email', 'document'];
    }
}
