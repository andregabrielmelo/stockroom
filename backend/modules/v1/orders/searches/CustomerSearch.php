<?php

declare(strict_types=1);

namespace app\modules\v1\orders\searches;

use app\core\exceptions\ValidationException;
use app\core\rest\SearchModelInterface;
use app\domain\orders\Customer;
use Override;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The customers list: `q` searches the name, email and document, ignoring case; `archived` (true
 * or false) filters.
 */
final class CustomerSearch extends Model implements SearchModelInterface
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

    #[Override]
    public function search(array $queryParameters): ActiveDataProvider
    {
        $this->load($queryParameters, '');
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        $customerTableName = Customer::tableName();
        $query = Customer::find();
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['or',
                ['ilike', "$customerTableName.name", $this->q],
                ['ilike', "$customerTableName.email", $this->q],
                ['ilike', "$customerTableName.document", $this->q],
            ]);
        }
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere(["$customerTableName.archived" => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }

        return new ActiveDataProvider(['query' => $query]);
    }
}
