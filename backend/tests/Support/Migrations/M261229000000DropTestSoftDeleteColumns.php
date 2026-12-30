<?php

declare(strict_types=1);

namespace tests\Support\Migrations;

use app\core\db\Migration;

/**
 * Removes what the tests of SoftDeleteBehavior needed (ADR 025): `deleted_at` on test_item and
 * test_step, test_flag's `status`, and test_flag_child.
 */
final class M261229000000DropTestSoftDeleteColumns extends Migration
{
    public function safeUp(): void
    {
        $this->dropTable('{{%test_flag_child}}');
        $this->dropColumn('{{%test_flag}}', 'status');
        $this->dropColumn('{{%test_step}}', 'deleted_at');
        $this->dropColumn('{{%test_item}}', 'deleted_at');
    }

    public function safeDown(): void
    {
        $this->addColumn('{{%test_item}}', 'deleted_at', $this->timestamptz());
        $this->addColumn('{{%test_step}}', 'deleted_at', $this->timestamptz());
        $this->addColumn('{{%test_flag}}', 'status', $this->string(20)->notNull()->defaultValue('active'));
        $this->createTable('{{%test_flag_child}}', [
            'id' => $this->bigPrimaryKey(),
            'flag_id' => $this->bigInteger()->notNull(),
        ]);
        $this->addForeignKey('test_flag_child_flag_id_fk', '{{%test_flag_child}}', 'flag_id', '{{%test_flag}}', 'id', 'RESTRICT');
    }
}
