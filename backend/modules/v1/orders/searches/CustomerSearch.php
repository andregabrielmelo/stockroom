<?php

declare(strict_types=1);

namespace app\modules\v1\orders\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\orders\Customer;
use Override;

/**
 * The customers list: `q` searches the name, email and document, ignoring case; `archived` (true
 * or false) filters.
 *
 * @extends SearchModel<Customer>
 */
final class CustomerSearch extends SearchModel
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

        return $query;
    }
}
