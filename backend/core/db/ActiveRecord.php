<?php

declare(strict_types=1);

namespace app\core\db;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\BooleanTypecastBehavior;
use DateTimeImmutable;
use Yii;
use yii\base\InvalidConfigException;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord as YiiActiveRecord;

/**
 * Base class of the app's models. Every model gets the same behaviors, for the columns the
 * migration template (`Migration`'s column sets) gives every table:
 *
 * | Key                                | Behavior                                                         |
 * | ---------------------------------- | ---------------------------------------------------------------- |
 * | BooleanTypecastBehavior::NAME      | booleans typecast from their `boolean` rules                     |
 * | `timestamp`                        | `created_at`, `updated_at` set on insert / update (timestamptz)  |
 * | `blameable`                        | `created_by`, `updated_by`: the signed-in user's id, or null     |
 * | AuditLogBehavior::NAME             | each insert, update and delete written to `audit_log`            |
 *
 * A model whose table lacks a behavior's columns, or that isn't audited, unsets it (a forgotten
 * one fails on the first save):
 *
 * ```php
 * public function behaviors(): array
 * {
 *     $behaviors = parent::behaviors();
 *     unset($behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);
 *
 *     return $behaviors;
 * }
 * ```
 *
 * delete() removes the row, as Yii's does. A model that keeps deleted rows (User) overrides it and
 * notDeletedCondition() and deletedCondition(), which ActiveQuery's notDeleted() and deleted() add;
 * here they add nothing. find() returns every row; ActiveController and SearchModel add
 * notDeleted(), so the API never shows a deleted row (ADR 025).
 *
 * A model with a `version` column returns it from optimisticLock() and defaults it to 0 in its
 * rules (a new record doesn't load the column's default); a stale update throws
 * StaleObjectException (a 409). fields() is the model's own: what clients see, dates through
 * DateHelper. Gii's template writes all three.
 */
abstract class ActiveRecord extends YiiActiveRecord
{
    /**
     * @return ActiveQuery<static>
     * @throws InvalidConfigException
     */
    public static function find(): ActiveQuery
    {
        /** @var ActiveQuery<static> */
        return Yii::createObject(ActiveQuery::class, [static::class]);
    }

    /**
     * The condition ActiveQuery::notDeleted() adds, its columns qualified with $alias; null when
     * every row counts. A model that keeps deleted rows overrides it.
     *
     * @return array<mixed>|null
     */
    public static function notDeletedCondition(string $alias): ?array
    {
        return null;
    }

    /**
     * The condition ActiveQuery::deleted() adds, its columns qualified with $alias; null when no
     * row is deleted. A model that keeps deleted rows overrides it.
     *
     * @return array<mixed>|null
     */
    public static function deletedCondition(string $alias): ?array
    {
        return null;
    }

    /**
     * The current time as the timestamptz columns take it.
     */
    protected static function now(): string
    {
        return new DateTimeImmutable()->format('Y-m-d H:i:s.uP');
    }

    /**
     * @return array<int|string, mixed>
     */
    public function behaviors(): array
    {
        return [
            BooleanTypecastBehavior::NAME => BooleanTypecastBehavior::class,
            'timestamp' => [
                'class' => TimestampBehavior::class,
                // The columns are timestamptz: a time string the model can send back at once, not
                // TimestampBehavior's time() nor an Expression (which stays in the model until a
                // refresh).
                'value' => self::now(...),
            ],
            // Its default value is the signed-in user's id, and null without a `user` component.
            'blameable' => ['class' => BlameableBehavior::class],
            AuditLogBehavior::NAME => [
                'class' => AuditLogBehavior::class,
                'ignored' => ['created_at', 'updated_at', 'created_by', 'updated_by', 'version'],
            ],
        ];
    }
}
