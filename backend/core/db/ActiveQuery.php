<?php

declare(strict_types=1);

namespace app\core\db;

use yii\db\ActiveQuery as YiiActiveQuery;

/**
 * The query every core ActiveRecord returns from find(): Yii's, every row. A model's own query
 * class extends it to add scopes (`UserActiveQuery::active()`), or behaviors
 * (SoftDeleteQueryBehavior's notDeleted() and deleted(), ADR 027).
 *
 * @template T of ActiveRecord|array = ActiveRecord|array<array-key, mixed>
 * @extends YiiActiveQuery<T>
 */
class ActiveQuery extends YiiActiveQuery {}
