<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\catalog\models\Product;
use app\domain\inventory\models\StockBalance;
use app\domain\inventory\models\StockMovement;
use app\domain\inventory\models\StockReservation;
use app\domain\users\enums\Role;
use app\domain\users\models\User;
use app\domain\workspaces\models\Workspace;
use app\domain\workspaces\services\DemoDataInterface;
use app\domain\workspaces\services\GuestServiceInterface;
use app\modules\v1\auth\controllers\AuthController;
use tests\Support\ApiTestCase;
use tests\Support\DomainFixtures;
use Yii;
use yii\db\Expression;

/**
 * POST /api/v1/auth/guest: a visitor gets a seeded workspace of their own, as a Manager, that no one
 * else sees and that is deleted when it expires.
 */
final class GuestTest extends ApiTestCase
{
    use DomainFixtures;

    public function testAGuestGetsASeededWorkspaceOfTheirOwnAsAManager(): void
    {
        $token = $this->post('/api/v1/auth/guest')->assertStatus(200)->json()['access_token'];
        $this->withToken($token);

        $me = $this->get('/api/v1/users/me')->assertStatus(200)->json();
        $this->assertSame(['manager'], $me['roles']);
        $this->assertNotContains('users:read', $me['permissions']);
        $this->get('/api/v1/users')->assertStatus(403);
        $dashboard = $this->get('/api/v1/dashboard')->assertStatus(200)->json();
        // 25 products, one of them deleted.
        $this->assertSame(24, $dashboard['products']['total']);
        $this->assertSame(['draft' => 2, 'confirmed' => 3, 'shipped' => 3, 'cancelled' => 1], $dashboard['orders']);
        $this->assertGreaterThan(0, $dashboard['products']['low_stock']);

        $guest = User::findOne($me['id']);
        $workspace = Workspace::findOne($guest?->workspace_id);
        $this->assertTrue($workspace?->is_guest);
        $this->assertNotSame(Workspace::shared()->id, $workspace->id);
    }

    public function testTheDemoDataAgreesWithItsLedger(): void
    {
        $this->post('/api/v1/auth/guest')->assertStatus(200);
        Yii::$app->workspace->id = (int) Workspace::find()->andWhere(['is_guest' => true])->max('id');

        foreach (Product::find()->with('balance')->all() as $product) {
            $balance = $product->balance;
            $this->assertInstanceOf(StockBalance::class, $balance);
            $moved = (int) StockMovement::find()->andWhere(['product_id' => $product->id])->sum('quantity_delta');
            $reserved = (int) StockReservation::find()->andWhere(['product_id' => $product->id])->sum('quantity');
            $this->assertSame([$moved, $reserved], [$balance->on_hand, $balance->reserved], $product->sku);
        }
    }

    public function testGuestsDontSeeEachOtherOrTheSharedWorkspace(): void
    {
        $this->product('SHARED-1');
        $first = $this->post('/api/v1/auth/guest')->assertStatus(200)->json()['access_token'];
        $second = $this->post('/api/v1/auth/guest')->assertStatus(200)->json()['access_token'];
        $this->withToken($first);
        $this->post('/api/v1/categories', ['name' => 'Only mine'])->assertStatus(201);

        $this->withToken($second);
        $names = array_column($this->get('/api/v1/categories', ['limit' => 100])->json()['items'], 'name');
        $skus = array_column($this->get('/api/v1/products', ['limit' => 100])->json()['items'], 'sku');

        $this->assertNotContains('Only mine', $names);
        $this->assertNotContains('SHARED-1', $skus);
    }

    public function testOneAddressGetsAFewGuestsAnHour(): void
    {
        Yii::$app->cache->set(['guest-sign-in', '127.0.0.1'], AuthController::GUEST_SIGN_INS, 60);

        $this->post('/api/v1/auth/guest')->assertStatus(429);
        $this->assertFalse(Workspace::find()->andWhere(['is_guest' => true])->exists());
    }

    public function testThereIsARoomLimitForGuests(): void
    {
        $rows = [];
        for ($i = 0; $i < GuestServiceInterface::MAX_ACTIVE_GUESTS; ++$i) {
            $rows[] = ['Guest', true, '2099-01-01 00:00:00+00'];
        }
        Yii::$app->db->createCommand()->batchInsert('{{%workspace}}', ['name', 'is_guest', 'expires_at'], $rows)->execute();

        $this->post('/api/v1/auth/guest')->assertStatus(429);
    }

    public function testExpiredGuestsAreDeletedWithEverythingTheyHad(): void
    {
        $shared = $this->product('SHARED-1');
        $token = $this->post('/api/v1/auth/guest')->assertStatus(200)->json()['access_token'];
        $this->withToken($token);
        $userId = $this->get('/api/v1/users/me')->json()['id'];
        $workspaceId = User::findOne($userId)?->workspace_id;
        Workspace::updateAll(['expires_at' => new Expression("now() - interval '1 minute'")], ['id' => $workspaceId]);

        $pruned = Yii::$container->get(GuestServiceInterface::class)->pruneExpired();

        $this->assertSame(1, $pruned);
        $this->assertNull(Workspace::findOne($workspaceId));
        $this->assertNull(User::findOne($userId));
        $this->assertSame([], Yii::$app->authManager->getAssignments($userId));
        $this->assertSame(0, (int) Yii::$app->db->createCommand("SELECT count(*) FROM {{%audit_log}} WHERE table_name = 'user' AND record_id = :id", [':id' => (string) $userId])->queryScalar());
        Yii::$app->workspace->id = Workspace::shared()->id;
        $this->assertNotNull(Product::findOne($shared->id));
        $this->get('/api/v1/users/me')->assertStatus(401);
    }

    public function testOnlyAnEmptyWorkspaceIsSeeded(): void
    {
        $this->product('KB-1');
        $this->signInAs(Role::Admin);

        $this->expectExceptionMessageIsOrContains('already has products');
        Yii::$container->get(DemoDataInterface::class)->seed();
    }
}
