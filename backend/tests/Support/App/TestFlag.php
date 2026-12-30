<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\db\ActiveRecord;

/**
 * A record whose deleted rows have their `is_deleted` flag set: its own conditions for
 * ActiveQuery's notDeleted() and deleted(), as User has for `deleted_at`.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_deleted
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
final class TestFlag extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%test_flag}}';
    }

    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
            [['is_deleted'], 'boolean'],
        ];
    }

    /**
     * @return array<string, bool>
     */
    public static function notDeletedCondition(string $alias): array
    {
        return ["$alias.is_deleted" => false];
    }

    /**
     * @return array<string, bool>
     */
    public static function deletedCondition(string $alias): array
    {
        return ["$alias.is_deleted" => true];
    }

    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        unset($behaviors['blameable']); // no created_by / updated_by

        return $behaviors;
    }
}
