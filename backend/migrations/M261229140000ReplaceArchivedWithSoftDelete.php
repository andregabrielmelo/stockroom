<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;
use yii\db\Expression;

/**
 * Categories, products and customers soft-delete (`deleted_at`) instead of being archived
 * (ADR 024). An archived row becomes a row deleted when it was last changed.
 */
final class M261229140000ReplaceArchivedWithSoftDelete extends Migration
{
    private const array TABLES = ['{{%category}}', '{{%product}}', '{{%customer}}'];

    public function safeUp(): void
    {
        foreach (self::TABLES as $table) {
            $this->addColumn($table, 'deleted_at', $this->softDeleteColumns()['deleted_at']);
            $this->update($table, ['deleted_at' => new Expression('updated_at')], ['archived' => true]);
            $this->dropColumn($table, 'archived');
        }
    }

    public function safeDown(): void
    {
        foreach (self::TABLES as $table) {
            $this->addColumn($table, 'archived', $this->boolean()->notNull()->defaultValue(false));
            $this->update($table, ['archived' => true], ['not', ['deleted_at' => null]]);
            $this->dropColumn($table, 'deleted_at');
        }
    }
}
