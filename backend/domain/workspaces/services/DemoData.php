<?php

declare(strict_types=1);

namespace app\domain\workspaces\services;

use app\core\exceptions\ValidationException;
use app\domain\catalog\models\Category;
use app\domain\catalog\models\Product;
use app\domain\inventory\services\StockServiceInterface;
use app\domain\orders\models\Customer;
use app\domain\orders\models\Order;
use app\domain\orders\models\OrderLine;
use app\domain\orders\services\OrderServiceInterface;
use LogicException;
use Override;
use yii\db\Connection;

/**
 * The sample data (DemoDataInterface says what it makes). Every name is made up: the
 * companies' addresses use the reserved `example` domain.
 */
final readonly class DemoData implements DemoDataInterface
{
    /** By category: SKU, name, price, minimum stock, units received (0: none, and the product is deleted). */
    private const array PRODUCTS = [
        'Peripherals' => [
            ['KB-100', 'Mechanical keyboard', '89.90', 5, 24],
            ['KB-200', 'Low-profile keyboard', '59.00', 5, 8],
            ['MS-100', 'Wireless mouse', '24.50', 10, 40],
            ['MS-200', 'Ergonomic mouse', '49.90', 4, 3],
            ['HS-100', 'USB headset', '39.00', 6, 15],
            ['WC-100', 'HD webcam', '69.00', 4, 12],
            ['KB-050', 'Membrane keyboard (discontinued)', '19.90', 0, 0],
        ],
        'Cables & adapters' => [
            ['CB-USBC-1M', 'USB-C cable, 1 m', '9.90', 25, 120],
            ['CB-USBC-2M', 'USB-C cable, 2 m', '12.90', 20, 60],
            ['CB-HDMI-2M', 'HDMI cable, 2 m', '11.50', 15, 45],
            ['AD-USBC-HDMI', 'USB-C to HDMI adapter', '19.90', 10, 6],
            ['AD-USBC-ETH', 'USB-C to Ethernet adapter', '22.00', 8, 20],
            ['PW-65W', '65 W USB-C charger', '34.90', 10, 25],
        ],
        'Networking' => [
            ['NW-SW8', '8-port gigabit switch', '45.00', 3, 10],
            ['NW-AP6', 'Wi-Fi 6 access point', '129.00', 2, 5],
            ['NW-CAT6-3M', 'Cat 6 patch cable, 3 m', '4.50', 50, 200],
            ['NW-CAT6-10M', 'Cat 6 patch cable, 10 m', '8.90', 20, 14],
        ],
        'Storage' => [
            ['ST-SSD1T', '1 TB external SSD', '99.00', 5, 18],
            ['ST-SSD2T', '2 TB external SSD', '169.00', 3, 4],
            ['ST-USB64', '64 GB USB flash drive', '8.50', 30, 90],
            ['ST-SD128', '128 GB microSD card', '14.90', 20, 35],
        ],
        'Office supplies' => [
            ['OF-NB-A5', 'A5 notebook, dotted', '6.50', 40, 150],
            ['OF-PEN-BLK', 'Gel pens, black, box of 12', '11.00', 15, 30],
            ['OF-DESKMAT', 'Felt desk mat', '27.00', 6, 9],
            ['OF-STAND', 'Aluminium laptop stand', '39.90', 5, 2],
        ],
    ];

    /** SKU, change, why. */
    private const array ADJUSTMENTS = [
        ['MS-100', -2, 'Damaged in transit'],
        ['OF-NB-A5', 5, 'Found in the spring count'],
    ];

    /** Name, email, tax number. */
    private const array CUSTOMERS = [
        ['Bluefin Design Studio', 'orders@bluefin.example', 'BDS-20391'],
        ['Harbor Lane Bakery', 'hello@harborlane.example', null],
        ['Kestrel Logistics', 'purchasing@kestrel.example', 'KL-77120'],
        ['Mapleton Public Library', 'it@mapleton-library.example', 'MPL-0042'],
        ['Orchid Dental Clinic', 'office@orchid-dental.example', null],
        ['Quarry Hill Architects', 'studio@quarryhill.example', 'QHA-55310'],
    ];

    /** Customer, lines (SKU => quantity), and the status the order ends in. */
    private const array ORDERS = [
        ['Kestrel Logistics', ['KB-100' => 5, 'MS-100' => 5, 'CB-USBC-1M' => 10], 'shipped'],
        ['Bluefin Design Studio', ['WC-100' => 2, 'HS-100' => 2], 'shipped'],
        ['Mapleton Public Library', ['OF-NB-A5' => 40, 'OF-PEN-BLK' => 4], 'shipped'],
        ['Mapleton Public Library', ['ST-USB64' => 20], 'cancelled'],
        ['Quarry Hill Architects', ['ST-SSD1T' => 3, 'AD-USBC-HDMI' => 3], 'confirmed'],
        ['Orchid Dental Clinic', ['NW-SW8' => 2, 'NW-CAT6-3M' => 12], 'confirmed'],
        ['Harbor Lane Bakery', ['KB-200' => 4], 'confirmed'],
        ['Bluefin Design Studio', ['PW-65W' => 6, 'CB-USBC-2M' => 6], 'draft'],
        ['Kestrel Logistics', ['NW-AP6' => 4], 'draft'],
    ];

    public function __construct(
        private Connection $db,
        private StockServiceInterface $stock,
        private OrderServiceInterface $orders,
    ) {}

    #[Override]
    public function seed(): void
    {
        if (Product::find()->exists()) {
            throw new LogicException('This workspace already has products: demo data goes in an empty one.');
        }
        $this->db->transaction(function (): void {
            $products = $this->products();
            foreach ($products as $product) {
                $received = $this->received($product->sku);
                if ($received > 0) {
                    $this->stock->receive($product->id, $received, 'Opening stock', null);
                }
            }
            foreach (self::ADJUSTMENTS as [$sku, $delta, $note]) {
                $this->stock->adjust($products[$sku]->id, $delta, $note, null);
            }
            $customers = $this->customers();
            foreach (self::ORDERS as [$customer, $quantities, $status]) {
                $order = new Order(['customer_id' => $customers[$customer]->id]);
                if (!$order->save()) {
                    throw new ValidationException($order->getErrors());
                }
                foreach ($quantities as $sku => $quantity) {
                    $line = new OrderLine(['order_id' => $order->id, 'product_id' => $products[$sku]->id, 'quantity' => $quantity]);
                    // The line raises this order's version, not a copy's.
                    $line->populateRelation('order', $order);
                    if (!$line->save()) {
                        throw new ValidationException($line->getErrors());
                    }
                }
                if ($status !== 'draft') {
                    $order = $this->orders->confirm($order, $order->version);
                }
                if ($status === 'shipped') {
                    $this->orders->ship($order, $order->version);
                } elseif ($status === 'cancelled') {
                    $this->orders->cancel($order, $order->version);
                }
            }
        });
    }

    /**
     * @return array<string, Product> by SKU
     */
    private function products(): array
    {
        $products = [];
        foreach (self::PRODUCTS as $categoryName => $rows) {
            $category = $this->saved(new Category(['name' => $categoryName]));
            foreach ($rows as [$sku, $name, $price, $minStock, $received]) {
                $products[$sku] = $this->saved(new Product([
                    'category_id' => $category->id,
                    'sku' => $sku,
                    'name' => $name,
                    'unit_price' => $price,
                    'min_stock' => $minStock,
                ]));
                if ($received === 0 && !$products[$sku]->softDelete()) {
                    throw new LogicException("The demo product $sku wasn't deleted.");
                }
            }
        }

        return $products;
    }

    private function received(string $sku): int
    {
        foreach (self::PRODUCTS as $rows) {
            foreach ($rows as $row) {
                if ($row[0] === $sku) {
                    return $row[4];
                }
            }
        }

        return 0;
    }

    /**
     * @return array<string, Customer> by name
     */
    private function customers(): array
    {
        $customers = [];
        foreach (self::CUSTOMERS as [$name, $email, $document]) {
            $customers[$name] = $this->saved(new Customer(['name' => $name, 'email' => $email, 'document' => $document]));
        }

        return $customers;
    }

    /**
     * @template T of Category|Product|Customer
     *
     * @param T $record
     *
     * @return T
     */
    private function saved(Category|Product|Customer $record): Category|Product|Customer
    {
        if (!$record->save()) {
            throw new LogicException('Demo data is invalid: ' . json_encode($record->getErrors(), JSON_THROW_ON_ERROR));
        }

        return $record;
    }
}
