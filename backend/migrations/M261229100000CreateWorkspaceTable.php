<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;

/**
 * Workspaces: the shared one everyone with an account works in, and one per guest, which
 * expires (ADR 017). Users belong to one; deleting a guest workspace deletes its guest user and,
 * through their own foreign keys, everything in it.
 */
final class M261229100000CreateWorkspaceTable extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%workspace}}', [
            'id' => $this->bigPrimaryKey(),
            'name' => $this->string(100)->notNull(),
            'is_guest' => $this->boolean()->notNull()->defaultValue(false),
            'expires_at' => $this->timestamptz(),
            ...$this->timestampColumns(),
        ]);
        $this->execute('ALTER TABLE {{%workspace}} ADD CONSTRAINT workspace_guest_expires_check CHECK (is_guest = (expires_at IS NOT NULL))');
        // Exactly one shared workspace.
        $this->execute('CREATE UNIQUE INDEX workspace_one_shared ON {{%workspace}} ((true)) WHERE NOT is_guest');
        $this->createIndex('workspace_expires_at', '{{%workspace}}', ['expires_at']);
        $this->insert('{{%workspace}}', ['name' => 'Stockroom']);

        $this->addColumn('{{%user}}', 'workspace_id', $this->bigInteger());
        $this->execute('UPDATE {{%user}} SET workspace_id = (SELECT id FROM {{%workspace}} WHERE NOT is_guest)');
        $this->alterColumn('{{%user}}', 'workspace_id', $this->bigInteger()->notNull());
        $this->addForeignKey('user_workspace_fk', '{{%user}}', 'workspace_id', '{{%workspace}}', 'id', 'CASCADE');
        $this->createIndex('user_workspace_id', '{{%user}}', ['workspace_id']);
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%user}}', 'workspace_id');
        $this->dropTable('{{%workspace}}');
    }
}
