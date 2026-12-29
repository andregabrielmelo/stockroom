<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;

/**
 * The catalog: categories, products, and each product's stock balance (on hand and reserved).
 * Rows belong to a workspace (ADR 021): deleting the workspace deletes them; within it, a
 * category or product that anything points at is archived, never deleted.
 */
final class M261229110000CreateCatalogTables extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%category}}', [
            'id' => $this->bigPrimaryKey(),
            'workspace_id' => $this->bigInteger()->notNull(),
            'name' => $this->string(100)->notNull(),
            'archived' => $this->boolean()->notNull()->defaultValue(false),
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
            ...$this->blameColumns(),
        ]);
        $this->addForeignKey('category_workspace_fk', '{{%category}}', 'workspace_id', '{{%workspace}}', 'id', 'CASCADE');
        $this->createIndex('category_workspace_name_unique', '{{%category}}', ['workspace_id', 'name'], true);

        $this->createTable('{{%product}}', [
            'id' => $this->bigPrimaryKey(),
            'workspace_id' => $this->bigInteger()->notNull(),
            'category_id' => $this->bigInteger()->notNull(),
            'sku' => $this->string(40)->notNull(),
            'name' => $this->string(150)->notNull(),
            'unit_price' => $this->decimal(12, 2)->notNull(),
            'min_stock' => $this->integer()->notNull()->defaultValue(0),
            'archived' => $this->boolean()->notNull()->defaultValue(false),
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
            ...$this->blameColumns(),
        ]);
        $this->addForeignKey('product_workspace_fk', '{{%product}}', 'workspace_id', '{{%workspace}}', 'id', 'CASCADE');
        $this->addForeignKey('product_category_fk', '{{%product}}', 'category_id', '{{%category}}', 'id');
        $this->createIndex('product_workspace_sku_unique', '{{%product}}', ['workspace_id', 'sku'], true);
        $this->createIndex('product_category_id', '{{%product}}', ['category_id']);
        $this->execute('ALTER TABLE {{%product}} ADD CONSTRAINT product_unit_price_check CHECK (unit_price >= 0)');
        $this->execute('ALTER TABLE {{%product}} ADD CONSTRAINT product_min_stock_check CHECK (min_stock >= 0)');

        // One row per product, created with it. on_hand changes only with a stock movement;
        // reserved, only when an order is confirmed, shipped or cancelled.
        $this->createTable('{{%stock_balance}}', [
            'product_id' => $this->bigInteger()->notNull(),
            'workspace_id' => $this->bigInteger()->notNull(),
            'on_hand' => $this->integer()->notNull()->defaultValue(0),
            'reserved' => $this->integer()->notNull()->defaultValue(0),
            'updated_at' => $this->timestamptz()->notNull()->defaultExpression('now()'),
        ]);
        $this->addPrimaryKey('stock_balance_pk', '{{%stock_balance}}', ['product_id']);
        $this->addForeignKey('stock_balance_product_fk', '{{%stock_balance}}', 'product_id', '{{%product}}', 'id', 'CASCADE');
        $this->addForeignKey('stock_balance_workspace_fk', '{{%stock_balance}}', 'workspace_id', '{{%workspace}}', 'id', 'CASCADE');
        $this->execute('ALTER TABLE {{%stock_balance}} ADD CONSTRAINT stock_balance_on_hand_check CHECK (on_hand >= 0)');
        $this->execute('ALTER TABLE {{%stock_balance}} ADD CONSTRAINT stock_balance_reserved_check CHECK (reserved >= 0 AND reserved <= on_hand)');
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%stock_balance}}');
        $this->dropTable('{{%product}}');
        $this->dropTable('{{%category}}');
    }
}
