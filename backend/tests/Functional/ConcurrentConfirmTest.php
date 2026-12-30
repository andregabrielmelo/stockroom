<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\inventory\models\StockBalance;
use app\domain\inventory\models\StockReservation;
use app\domain\orders\models\Order;
use app\domain\orders\models\OrderLine;
use app\domain\workspaces\models\Workspace;
use Override;
use RuntimeException;
use tests\Support\DomainFixtures;
use tests\Support\TestCase;
use Yii;

/**
 * Two orders confirmed at the same moment, in two processes, for the last 5 units: exactly one
 * gets them. Unlike the other tests, this one commits its data (another process can't see an
 * uncommitted transaction), in a workspace of its own that it deletes afterwards.
 */
final class ConcurrentConfirmTest extends TestCase
{
    use DomainFixtures;

    private ?Workspace $workspace = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Yii::$app->db->getTransaction()?->rollBack();
        $this->workspace = $this->guestWorkspace();
        Yii::$app->workspace->id = $this->workspace->id;
    }

    #[Override]
    protected function tearDown(): void
    {
        // A failed test may leave its transaction open. Everything in the workspace goes with it
        // (ON DELETE CASCADE).
        Yii::$app->db->getTransaction()?->rollBack();
        $this->workspace?->delete();
        parent::tearDown();
    }

    public function testTwoConfirmsForTheLastUnitsReserveThemOnce(): void
    {
        $product = $this->product('LAST-5');
        $this->setStock($product, 5);
        $customer = $this->customer();
        $first = $this->draft($customer->id, $product->id);
        $second = $this->draft($customer->id, $product->id);

        // Hold the balance, start both confirms, and let go once both are waiting for it: they
        // then compete for the lock, not one after the other.
        $hold = Yii::$app->db->beginTransaction();
        Yii::$app->db->createCommand('SELECT 1 FROM {{%stock_balance}} WHERE product_id = :id FOR UPDATE', [':id' => $product->id])->execute();
        $processes = [$this->start($first->id), $this->start($second->id)];
        $waited = $this->waitForLockWaiters(2);
        $hold->commit();
        $results = array_map($this->finish(...), $processes);
        $this->assertTrue($waited, 'The two confirms never waited for the stock balance: ' . implode(' | ', $results));

        sort($results);
        $this->assertSame(['confirmed', 'refused'], $results);
        $balance = StockBalance::findOne(['product_id' => $product->id]);
        $this->assertSame([5, 5], [$balance?->on_hand, $balance?->reserved]);
        $this->assertSame(1, (int) StockReservation::find()->count());
    }

    /**
     * A draft for 5 units of the product, committed.
     */
    private function draft(int $customerId, int $productId): Order
    {
        $order = new Order(['customer_id' => $customerId]);
        $this->assertTrue($order->save());
        $this->assertTrue(new OrderLine(['order_id' => $order->id, 'product_id' => $productId, 'quantity' => 5])->save());

        return $order;
    }

    /**
     * @return array{resource, resource, resource}
     */
    private function start(int $orderId): array
    {
        $script = __DIR__ . '/../bin/confirm-order';
        // @phpstan-ignore disallowed.function (the point of the test: a second process, with its own connection; the arguments are a list, never a shell string)
        $process = proc_open([PHP_BINARY, $script, (string) $this->workspace?->id, (string) $orderId], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            throw new RuntimeException('Could not start confirm-order.');
        }

        return [$process, $pipes[1], $pipes[2]];
    }

    /**
     * What the process printed: `confirmed` or `refused`, or its error.
     *
     * @param array{resource, resource, resource} $started
     */
    private function finish(array $started): string
    {
        [$process, $output, $errors] = $started;
        $result = stream_get_contents($output) . stream_get_contents($errors);
        proc_close($process);

        return $result;
    }

    private function waitForLockWaiters(int $count): bool
    {
        $deadline = microtime(true) + 15;
        while (microtime(true) < $deadline) {
            // Inside a transaction the statistics views keep their first snapshot.
            Yii::$app->db->createCommand('SELECT pg_stat_clear_snapshot()')->execute();
            $waiting = (int) Yii::$app->db->createCommand(
                "SELECT count(*) FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'",
            )->queryScalar();
            if ($waiting >= $count) {
                return true;
            }
            usleep(50_000);
        }

        return false;
    }
}
