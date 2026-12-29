<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;

/**
 * The stock ledger: one row per physical change of a product's stock, never updated or deleted
 * (ADR 022). A receipt adds, a shipment (an order leaving) removes, an adjustment corrects either
 * way and says why. quantity_delta is signed; the sum of a product's deltas is its on_hand.
 */
final class M261229120000CreateStockMovementTable extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%stock_movement}}', [
            'id' => $this->bigPrimaryKey(),
            'workspace_id' => $this->bigInteger()->notNull(),
            'product_id' => $this->bigInteger()->notNull(),
            'type' => $this->string(16)->notNull(),
            'quantity_delta' => $this->integer()->notNull(),
            // What caused it, when something did: an order, for a shipment.
            'reference_type' => $this->string(20),
            'reference_id' => $this->bigInteger(),
            'note' => $this->string(255),
            // The client's Idempotency-Key: a retried request finds the movement it made.
            'idempotency_key' => $this->string(64),
            'created_at' => $this->timestamptz()->notNull()->defaultExpression('now()'),
            'created_by' => $this->bigInteger(),
        ]);
        $this->addForeignKey('stock_movement_workspace_fk', '{{%stock_movement}}', 'workspace_id', '{{%workspace}}', 'id', 'CASCADE');
        $this->addForeignKey('stock_movement_product_fk', '{{%stock_movement}}', 'product_id', '{{%product}}', 'id');
        $this->execute("ALTER TABLE {{%stock_movement}} ADD CONSTRAINT stock_movement_type_check CHECK (type IN ('receipt', 'shipment', 'adjustment'))");
        $this->execute(<<<'SQL'
            ALTER TABLE {{%stock_movement}} ADD CONSTRAINT stock_movement_delta_check CHECK (
                quantity_delta <> 0
                AND (type <> 'receipt' OR quantity_delta > 0)
                AND (type <> 'shipment' OR quantity_delta < 0)
            )
            SQL);
        $this->execute("ALTER TABLE {{%stock_movement}} ADD CONSTRAINT stock_movement_adjustment_note_check CHECK (type <> 'adjustment' OR coalesce(trim(note), '') <> '')");
        $this->execute('ALTER TABLE {{%stock_movement}} ADD CONSTRAINT stock_movement_reference_check CHECK ((reference_type IS NULL) = (reference_id IS NULL))');
        $this->execute('CREATE UNIQUE INDEX stock_movement_idempotency_key_unique ON {{%stock_movement}} (workspace_id, idempotency_key) WHERE idempotency_key IS NOT NULL');
        $this->createIndex('stock_movement_product_id', '{{%stock_movement}}', ['product_id', 'id']);
        $this->createIndex('stock_movement_workspace_id', '{{%stock_movement}}', ['workspace_id', 'id']);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%stock_movement}}');
    }
}
