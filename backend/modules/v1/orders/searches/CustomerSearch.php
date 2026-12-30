<?php

declare(strict_types=1);

namespace app\modules\v1\orders\searches;

use app\core\base\SearchModel;
use app\domain\orders\models\Customer;
use Override;
use yii\db\ActiveQuery;

/**
 * The customers list: `q` searches the name, email and document, ignoring case. Deleted
 * customers are left out; `deleted=true` lists only them (`true` or `false`, anything else is a
 * 422).
 *
 * @extends SearchModel<Customer>
 */
final class CustomerSearch extends SearchModel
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
        $customerTableName = Customer::tableName();
        $query = Customer::find();
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere(['or',
                ['ilike', "$customerTableName.name", $this->q],
                ['ilike', "$customerTableName.email", $this->q],
                ['ilike', "$customerTableName.document", $this->q],
            ]);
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
