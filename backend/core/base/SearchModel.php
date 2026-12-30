<?php

declare(strict_types=1);

namespace app\core\base;

use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use app\core\exceptions\ValidationException;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * A list's search: turns the request's query parameters into the list's query. It has `q` (a
 * text search, at most 200 characters) and loads and validates the parameters (a 422 when one is
 * invalid). A subclass declares its filters (attributes, and rules after ...parent::rules()) and
 * builds the query in query(): the conditions for `q` and its filters, columns qualified by the
 * table name, and the relations its list eager-loads. `fields` and `expand` are the serializer's:
 * they shape the JSON, not the query. ActiveController's index uses it ($searchModelClass).
 *
 * @template T of ActiveRecord
 */
abstract class SearchModel extends Model
{
    /** Mixed, so that `q[]=x` is a 422 rather than a TypeError. */
    public mixed $q = null;

    /**
     * @return array<int, mixed>
     */
    public function rules(): array
    {
        return [
            [['q'], 'trim'],
            [['q'], 'string', 'max' => 200],
        ];
    }

    /**
     * @param array<array-key, mixed> $queryParameters the request's query parameters
     *
     * @throws ValidationException when a parameter is invalid
     */
    final public function search(array $queryParameters): ActiveDataProvider
    {
        $this->load($queryParameters, '');
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        return new ActiveDataProvider(['query' => $this->query()]);
    }

    /**
     * The list's query, built from the validated attributes.
     *
     * @return ActiveQuery<T>
     */
    abstract protected function query(): ActiveQuery;
}
