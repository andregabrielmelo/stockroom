<?php

declare(strict_types=1);

namespace app\domain\workspaces\components;

use LogicException;
use yii\base\Component;

/**
 * The workspace the running code works in: every WorkspaceRecord query is limited to it, and new
 * records join it. The API sets it from the signed-in user (web.php, the user component's
 * afterLogin); console commands set it themselves.
 *
 * Kept apart from the `user` component so code under core/, which the console also runs, never
 * reaches for the signed-in user.
 */
final class CurrentWorkspace extends Component
{
    public ?int $id = null;

    /**
     * The current workspace's id.
     *
     * @throws LogicException when no workspace is set: a query without one would see every workspace
     */
    public function requireId(): int
    {
        return $this->id ?? throw new LogicException('No current workspace: sign in, or set Yii::$app->workspace->id.');
    }
}
