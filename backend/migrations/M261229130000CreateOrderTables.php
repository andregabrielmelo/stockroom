<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;

/**
 * Customers, their orders and the order lines, and the stock reservations of confirmed orders
 * (ADR 023). An order moves draft → confirmed → shipped, or to cancelled from draft or confirmed;
 * a confirmed order holds one reservation per line until it ships or is cancelled. Customers are
 * soft-deleted (`deleted_at`, ADR 027), since orders point at them.
 */
final class M261229130000CreateOrderTables extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%customer}}', [
            'id' => $this->bigPrimaryKey(),
            'workspace_id' => $this->bigInteger()->notNull(),
            'name' => $this->string(150)->notNull(),
            'email' => $this->string(255),
            // A tax or company number, as the customer writes it.
            'document' => $this->string(32),
            'deleted_at' => $this->timestamptz(),
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
            ...$this->blameColumns(),
        ]);
        $this->addForeignKey('customer_workspace_fk', '{{%customer}}', 'workspace_id', '{{%workspace}}', 'id', 'CASCADE');
        $this->createIndex('customer_workspace_id', '{{%customer}}', ['workspace_id', 'name']);

        $this->createTable('{{%order}}', [
            'id' => $this->bigPrimaryKey(),
            'workspace_id' => $this->bigInteger()->notNull(),
            'customer_id' => $this->bigInteger()->notNull(),
            'status' => $this->string(16)->notNull()->defaultValue('draft'),
            // The sum of the lines, kept by OrderService; exact.
            'total' => $this->decimal(14, 2)->notNull()->defaultValue(0),
            'confirmed_at' => $this->timestamptz(),
            'shipped_at' => $this->timestamptz(),
            'cancelled_at' => $this->timestamptz(),
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
            ...$this->blameColumns(),
        ]);
        $this->addForeignKey('order_workspace_fk', '{{%order}}', 'workspace_id', '{{%workspace}}', 'id', 'CASCADE');
        $this->addForeignKey('order_customer_fk', '{{%order}}', 'customer_id', '{{%customer}}', 'id');
        $this->execute("ALTER TABLE {{%order}} ADD CONSTRAINT order_status_check CHECK (status IN ('draft', 'confirmed', 'shipped', 'cancelled'))");
        $this->execute('ALTER TABLE {{%order}} ADD CONSTRAINT order_total_check CHECK (total >= 0)');
        $this->execute(<<<'SQL'
            ALTER TABLE {{%order}} ADD CONSTRAINT order_dates_check CHECK (
                (status = 'draft') = (confirmed_at IS NULL AND cancelled_at IS NULL)
                AND (status = 'shipped') = (shipped_at IS NOT NULL)
                AND (status = 'cancelled') = (cancelled_at IS NOT NULL)
            )
            SQL);
        $this->createIndex('order_workspace_status', '{{%order}}', ['workspace_id', 'status']);
        $this->createIndex('order_customer_id', '{{%order}}', ['customer_id']);

        $this->createTable('{{%order_line}}', [
            'id' => $this->bigPrimaryKey(),
            'workspace_id' => $this->bigInteger()->notNull(),
            'order_id' => $this->bigInteger()->notNull(),
            'product_id' => $this->bigInteger()->notNull(),
            'quantity' => $this->integer()->notNull(),
            // The product's price while the order is a draft; frozen when it is confirmed.
            'unit_price' => $this->decimal(12, 2)->notNull(),
        ]);
        $this->addForeignKey('order_line_workspace_fk', '{{%order_line}}', 'workspace_id', '{{%workspace}}', 'id', 'CASCADE');
        $this->addForeignKey('order_line_order_fk', '{{%order_line}}', 'order_id', '{{%order}}', 'id', 'CASCADE');
        $this->addForeignKey('order_line_product_fk', '{{%order_line}}', 'product_id', '{{%product}}', 'id');
        $this->execute('ALTER TABLE {{%order_line}} ADD CONSTRAINT order_line_quantity_check CHECK (quantity > 0)');
        $this->execute('ALTER TABLE {{%order_line}} ADD CONSTRAINT order_line_unit_price_check CHECK (unit_price >= 0)');
        $this->createIndex('order_line_order_product', '{{%order_line}}', ['order_id', 'product_id'], true);
        $this->createIndex('order_line_product_id', '{{%order_line}}', ['product_id']);

        $this->createTable('{{%stock_reservation}}', [
            'id' => $this->bigPrimaryKey(),
            'workspace_id' => $this->bigInteger()->notNull(),
            'order_id' => $this->bigInteger()->notNull(),
            'product_id' => $this->bigInteger()->notNull(),
            'quantity' => $this->integer()->notNull(),
            'created_at' => $this->timestamptz()->notNull()->defaultExpression('now()'),
        ]);
        $this->addForeignKey('stock_reservation_workspace_fk', '{{%stock_reservation}}', 'workspace_id', '{{%workspace}}', 'id', 'CASCADE');
        $this->addForeignKey('stock_reservation_order_fk', '{{%stock_reservation}}', 'order_id', '{{%order}}', 'id');
        $this->addForeignKey('stock_reservation_product_fk', '{{%stock_reservation}}', 'product_id', '{{%product}}', 'id');
        $this->execute('ALTER TABLE {{%stock_reservation}} ADD CONSTRAINT stock_reservation_quantity_check CHECK (quantity > 0)');
        $this->createIndex('stock_reservation_order_product', '{{%stock_reservation}}', ['order_id', 'product_id'], true);
        $this->createIndex('stock_reservation_product_id', '{{%stock_reservation}}', ['product_id']);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%stock_reservation}}');
        $this->dropTable('{{%order_line}}');
        $this->dropTable('{{%order}}');
        $this->dropTable('{{%customer}}');
    }
}
