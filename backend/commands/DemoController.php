<?php

declare(strict_types=1);

namespace app\commands;

use app\domain\workspaces\models\Workspace;
use app\domain\workspaces\services\DemoDataInterface;
use app\domain\workspaces\services\GuestServiceInterface;
use Yii;
use yii\base\Module;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * The demo: sample data, and the clean-up of expired guests.
 */
final class DemoController extends Controller
{
    public function __construct(
        string $id,
        Module $module,
        private readonly DemoDataInterface $demoData,
        private readonly GuestServiceInterface $guests,
        array $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * Fills an empty workspace with fictional sample data (`./yii demo/seed`, the shared one;
     * `./yii demo/seed 7`, workspace 7).
     */
    public function actionSeed(?int $workspace = null): int
    {
        $target = $workspace === null ? Workspace::shared() : Workspace::findOne($workspace);
        if ($target === null) {
            $this->stderr("No workspace $workspace.\n");

            return ExitCode::DATAERR;
        }
        Yii::$app->workspace->id = $target->id;
        $this->demoData->seed();
        $this->stdout("Workspace $target->id ($target->name) has the demo data.\n");

        return ExitCode::OK;
    }

    /**
     * Deletes the guests whose time is up (`./yii demo/prune`, from cron). Signing in as a guest
     * also prunes, so this only keeps a quiet server tidy.
     */
    public function actionPrune(): int
    {
        $count = $this->guests->pruneExpired();
        $this->stdout("Deleted $count expired guests.\n");

        return ExitCode::OK;
    }
}
