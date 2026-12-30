<?php

declare(strict_types=1);

namespace app\modules\v1\orders\searches;

use app\core\exceptions\ValidationException;
use app\domain\orders\Customer;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The customers list: `q` searches the name, email and document, ignoring case; `archived` (true
 * or false) filters.
 */
final class CustomerSearch extends Model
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

        $customers = Customer::tableName();
        $query = Customer::find();
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['or',
                ['ilike', "$customers.name", $this->q],
                ['ilike', "$customers.email", $this->q],
                ['ilike', "$customers.document", $this->q],
            ]);
        }
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere(["$customers.archived" => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }

        return new ActiveDataProvider(['query' => $query]);
    }
}
