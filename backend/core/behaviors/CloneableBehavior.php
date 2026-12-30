<?php

declare(strict_types=1);

namespace app\core\behaviors;

use Throwable;
use yii\base\Behavior;
use yii\base\Event;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\base\ModelEvent;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * Copies a record, and the records it owns, in one transaction:
 * `$copy = $project->cloneActiveRecord(['name' => 'Project (copy)'])`.
 *
 * - Copied: $fields (every column when empty), except the primary key. It looks at no other
 *   behavior: Yii's timestamp and blame behaviors set their columns on the copy's insert anyway,
 *   and a column that must start afresh (a position, so the copy goes last) is passed as null.
 * - $relations: hasOne or hasMany relations whose records belong to this one: their foreign key
 *   points at this record's primary key, with no via(). Each record the relation returns is copied
 *   and pointed at the copy, so a relation that leaves records out (soft-deleted ones) leaves them
 *   behind. One with its own CloneableBehavior is copied with its own $fields and $relations, so
 *   nested records follow; one without gets every column.
 * - Events: EVENT_BEFORE_CLONE (a ModelEvent) before the copy is saved (setting $isValid to false
 *   cancels the clone), EVENT_AFTER_CLONE once the copy and its related copies are saved. Both run
 *   inside the transaction and are raised on the source (the event's sender).
 *
 * @extends Behavior<ActiveRecord>
 */
final class CloneableBehavior extends Behavior
{
    /** The name models attach the behavior with. */
    public const string NAME = 'cloneable';

    public const string EVENT_BEFORE_CLONE = 'beforeClone';
    public const string EVENT_AFTER_CLONE = 'afterClone';

    /** @var list<string> Columns to copy; empty copies every column but the primary key. */
    public array $fields = [];

    /** @var list<string> Relations whose records are copied with this one. */
    public array $relations = [];

    /**
     * @param array<string, mixed> $attributes set on the copy after copying, as safe attributes of $scenario
     *
     * @return ActiveRecord|null null when an EVENT_BEFORE_CLONE handler cancelled the clone; a copy
     *     with errors (a related copy's under its path, `steps.1.name`) when it or a related copy was
     *     invalid, and then nothing is saved; otherwise the saved copy
     *
     * @throws InvalidConfigException when $relations names a relation this record doesn't own
     * @throws Throwable
     */
    public function cloneActiveRecord(array $attributes = [], string $scenario = Model::SCENARIO_DEFAULT): ?ActiveRecord
    {
        $source = $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a record.');

        $transaction = $source::getDb()->beginTransaction();
        try {
            $copy = $this->copyOf($source);
            $copy->setScenario($scenario);
            $copy->setAttributes($attributes);

            $event = new ModelEvent();
            $source->trigger(self::EVENT_BEFORE_CLONE, $event);
            if (!$event->isValid) {
                $transaction->rollBack();

                return null;
            }

            if ($copy->save()) {
                $copy->addErrors($this->cloneRelations($source, $copy, ''));
            }
            if ($copy->hasErrors()) {
                $transaction->rollBack();

                return $copy;
            }

            $source->trigger(self::EVENT_AFTER_CLONE, new Event());
            $transaction->commit();

            return $copy;
        } catch (Throwable $e) {
            $transaction->rollBack();

            throw $e;
        }
    }

    /**
     * A new record of $record's class with the columns this behavior copies.
     */
    private function copyOf(ActiveRecord $record): ActiveRecord
    {
        $class = $record::class;
        $copy = new $class();
        $copy->setAttributes($record->getAttributes($this->fields === [] ? null : $this->fields, $record::primaryKey()), false);

        return $copy;
    }

    /**
     * Copies $source's related records onto $copy, and theirs through their own behavior, until one
     * is invalid. $prefix is where $source's errors go (`steps.1.`), so an error says which record failed.
     *
     * @return array<string, array<string>> the invalid related copy's errors by path; empty when every copy was saved
     *
     * @throws InvalidConfigException
     */
    private function cloneRelations(ActiveRecord $source, ActiveRecord $copy, string $prefix): array
    {
        foreach ($this->relations as $name) {
            $query = $source->getRelation($name);
            if (!$query instanceof ActiveQuery || $query->via !== null || array_values($query->link) !== $source::primaryKey()) {
                throw new InvalidConfigException(
                    $source::class . "::$name can't be cloned: its records must point at this record's primary key, without via().",
                );
            }
            $records = $query->multiple ? $query->all() : [$query->one()];

            foreach (array_values($records) as $index => $record) {
                if (!$record instanceof ActiveRecord) { // a hasOne with no record
                    continue;
                }
                $path = $prefix . $name . ($query->multiple ? ".$index" : '') . '.';

                // A record without a CloneableBehavior of its own gets every column and no relations.
                $behavior = new self();
                foreach ($record->behaviors as $attached) {
                    if ($attached instanceof self) {
                        $behavior = $attached;
                        break;
                    }
                }

                $recordCopy = $behavior->copyOf($record);
                foreach ($query->link as $foreignKey => $primaryKey) {
                    $recordCopy->setAttribute($foreignKey, $copy->getAttribute($primaryKey));
                }
                if (!$recordCopy->save()) {
                    $errors = [];
                    foreach ($recordCopy->errors as $attribute => $messages) {
                        $errors[$path . $attribute] = $messages;
                    }

                    return $errors;
                }
                $errors = $behavior->cloneRelations($record, $recordCopy, $path);
                if ($errors !== []) {
                    return $errors;
                }
            }
        }

        return [];
    }
}
