<?php

declare(strict_types=1);

namespace app\domain\workspaces\services;

use app\domain\catalog\models\Category;
use app\domain\catalog\models\Product;
use app\domain\orders\models\Customer;
use app\domain\orders\models\Order;
use app\domain\users\enums\Role;
use app\domain\users\enums\UserStatus;
use app\domain\users\models\User;
use app\domain\workspaces\models\Workspace;
use LogicException;
use Override;
use Yii;
use yii\base\Security;
use yii\db\Connection;
use yii\db\Expression;
use yii\rbac\ManagerInterface;
use yii\web\TooManyRequestsHttpException;

/**
 * Guests (GuestServiceInterface says what each method does). A plain class, built by
 * config/common.php (ADR 003).
 */
final readonly class GuestService implements GuestServiceInterface
{
    /** The tables AuditLogBehavior writes about that a guest's data lives in. */
    private const array AUDITED = [Category::class, Product::class, Customer::class, Order::class, User::class];

    public function __construct(
        private Connection $db,
        private DemoDataInterface $demoData,
        private ManagerInterface $authManager,
        private Security $security,
    ) {}

    #[Override]
    public function createGuest(): User
    {
        $this->pruneExpired();
        $active = Workspace::find()->andWhere(['is_guest' => true])->andWhere(['>', 'expires_at', new Expression('now()')])->count();
        if ($active >= self::MAX_ACTIVE_GUESTS) {
            throw new TooManyRequestsHttpException(Yii::t('app/error', 'Too many guests are trying Stockroom right now. Try again later.'));
        }
        $role = $this->authManager->getRole(Role::Manager->value) ?? throw new LogicException('Run ./yii rbac/sync.');
        $previous = Yii::$app->workspace->id;

        try {
            /** @var User */
            return $this->db->transaction(function () use ($role): User {
                $workspace = new Workspace([
                    'name' => 'Guest',
                    'is_guest' => true,
                    'expires_at' => new Expression('now() + make_interval(hours => :hours)', [':hours' => self::GUEST_HOURS]),
                ]);
                $workspace->save(false);
                Yii::$app->workspace->id = $workspace->id;

                $user = new User([
                    'name' => 'Guest',
                    'email' => 'guest-' . bin2hex(random_bytes(8)) . '@guest.invalid',
                    'status' => UserStatus::Active->value,
                ]);
                // Nobody signs in with it: the guest only ever has the token issued now. The
                // lowest cost, since it guards nothing guessable.
                $user->password_hash = $this->security->generatePasswordHash(bin2hex(random_bytes(32)), 4);
                $user->save(false);
                $this->authManager->assign($role, $user->id);

                $this->demoData->seed();
                Yii::info(['message' => 'Guest created', 'user_id' => $user->id, 'workspace_id' => $workspace->id], 'business');

                return $user;
            });
        } finally {
            Yii::$app->workspace->id = $previous;
        }
    }

    #[Override]
    public function pruneExpired(): int
    {
        $expired = Workspace::find()
            ->andWhere(['is_guest' => true])
            ->andWhere(['<=', 'expires_at', new Expression('now()')])
            ->select('id')
            ->column();
        foreach ($expired as $workspaceId) {
            $this->db->transaction(function () use ($workspaceId): void {
                $userIds = User::find()->andWhere(['workspace_id' => $workspaceId])->select('id')->column();
                foreach ($userIds as $userId) {
                    $this->authManager->revokeAll($userId);
                }
                foreach (self::AUDITED as $class) {
                    $table = $class::getTableSchema()->fullName;
                    $this->db->createCommand(
                        "DELETE FROM {{%audit_log}} WHERE table_name = :table AND record_id IN (SELECT id::text FROM {{%$table}} WHERE workspace_id = :workspace)",
                        [':table' => $table, ':workspace' => $workspaceId],
                    )->execute();
                }
                // Everything in it, its users included, goes with it (ON DELETE CASCADE).
                Workspace::deleteAll(['id' => $workspaceId, 'is_guest' => true]);
            });
        }
        if ($expired !== []) {
            Yii::info(['message' => 'Guests pruned', 'count' => count($expired)], 'business');
        }

        return count($expired);
    }
}
