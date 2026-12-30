<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\exceptions\ValidationException;
use yii\data\ActiveDataProvider;

/**
 * A list's search: turns the request's query parameters into the list's query (`q`, the filters,
 * the relations to eager-load). ActiveController's index uses it ($searchModelClass); `fields` and
 * `expand` only shape the serialized items.
 */
interface SearchModelInterface
{
    /**
     * @param array<array-key, mixed> $queryParameters the request's query parameters
     *
     * @throws ValidationException when a parameter is invalid (a 422)
     */
    public function search(array $queryParameters): ActiveDataProvider;
}
