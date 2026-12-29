<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveRecord;
use LogicException;
use Override;
use yii\base\InvalidConfigException;

/**
 * A workspace: the shared one, or a guest's own, which expires (ADR 021). Every WorkspaceRecord
 * belongs to one, and so does every user.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_guest
 * @property string|null $expires_at
 * @property string $created_at
 * @property string $updated_at
 */
final class Workspace extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%workspace}}';
    }

    /**
     * The shared workspace, which the migration creates.
     *
     * @throws InvalidConfigException
     */
    public static function shared(): self
    {
        return self::find()->andWhere(['is_guest' => false])->one()
            ?? throw new LogicException('The shared workspace is missing: run ./yii migrate.');
    }

    /**
     * @return array<int|string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        unset($behaviors['blameable'], $behaviors[SoftDeleteBehavior::NAME], $behaviors[AuditLogBehavior::NAME]);

        return $behaviors;
    }

    /**
     * @return list<array<int|string, mixed>>
     */
    #[Override]
    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
            [['is_guest'], 'boolean'],
        ];
    }
}
