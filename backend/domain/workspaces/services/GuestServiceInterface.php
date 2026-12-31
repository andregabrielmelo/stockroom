<?php

declare(strict_types=1);

namespace app\domain\workspaces\services;

use app\domain\users\models\User;
use yii\web\TooManyRequestsHttpException;

/**
 * Guests: visitors who try Stockroom without signing up (ADR 017). Each gets a workspace of
 * their own, filled with demo data, and a Manager account in it, both deleted after
 * GUEST_HOURS. Bound to GuestService in config/common.php (ADR 006).
 */
interface GuestServiceInterface
{
    /** How long a guest's workspace lives. */
    public const int GUEST_HOURS = 24;
    /** The most guest workspaces alive at once. */
    public const int MAX_ACTIVE_GUESTS = 100;

    /**
     * A new guest: their workspace (seeded) and their account, a Manager there. Expired guests
     * are pruned first.
     *
     * @throws TooManyRequestsHttpException MAX_ACTIVE_GUESTS are already alive
     */
    public function createGuest(): User;

    /**
     * Deletes the guests whose time is up: their workspaces with everything in them, their
     * accounts, role assignments and audit entries.
     *
     * @return int how many guests were deleted
     */
    public function pruneExpired(): int;
}
