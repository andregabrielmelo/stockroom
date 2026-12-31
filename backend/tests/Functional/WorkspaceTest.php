<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\users\enums\Role;
use app\domain\workspaces\models\Workspace;
use LogicException;
use tests\Support\ApiTestCase;
use Yii;

/**
 * Workspaces (ADR 017): users belong to one, and the users admin sees only its own.
 */
final class WorkspaceTest extends ApiTestCase
{
    public function testNewUsersJoinTheSharedWorkspace(): void
    {
        $user = $this->haveUser();

        $this->assertSame(Workspace::shared()->id, $user->workspace_id);
    }

    public function testSigningInMakesTheUsersWorkspaceCurrent(): void
    {
        $guest = $this->guestWorkspace();
        Yii::$app->workspace->id = $guest->id;
        $user = $this->haveUser();
        Yii::$app->workspace->id = Workspace::shared()->id;

        $this->signInAsUser($user);
        $this->get('/api/v1/users/me')->assertStatus(200);

        $this->assertSame($guest->id, Yii::$app->workspace->id);
    }

    public function testTheUsersAdminSeesOnlyItsWorkspace(): void
    {
        $guest = $this->guestWorkspace();
        Yii::$app->workspace->id = $guest->id;
        $guestUser = $this->haveUser(['name' => 'Guest user']);
        Yii::$app->workspace->id = Workspace::shared()->id;

        $this->signInAs(Role::Admin);
        $names = array_column($this->get('/api/v1/users', ['limit' => 100])->assertStatus(200)->json()['items'], 'name');

        $this->assertNotContains('Guest user', $names);
        $this->get("/api/v1/users/$guestUser->id")->assertStatus(404);
    }

    public function testWithoutAWorkspaceNothingIsQueried(): void
    {
        Yii::$app->workspace->id = null;

        $this->expectException(LogicException::class);
        Yii::$app->workspace->requireId();
    }

    private function guestWorkspace(): Workspace
    {
        $workspace = new Workspace(['name' => 'Guest', 'is_guest' => true, 'expires_at' => '2099-01-01T00:00:00Z']);
        $this->assertTrue($workspace->save());

        return $workspace;
    }
}
