<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\enums\Role;
use tests\Support\ApiTestCase;
use tests\Support\DomainFixtures;
use yii\db\StaleObjectException;

/**
 * /api/customers: managers keep the customers, clerks choose from them.
 */
final class CustomersTest extends ApiTestCase
{
    use DomainFixtures;

    public function testManagersCreateEditDeleteAndRestoreCustomers(): void
    {
        $this->signInAs(Role::Manager);

        $customer = $this->post('/api/customers', ['name' => ' Acme Ltd. ', 'email' => 'buyer@acme.test', 'document' => ''])
            ->assertStatus(201)
            ->assertJsonContains(['name' => 'Acme Ltd.', 'email' => 'buyer@acme.test', 'document' => null, 'deleted_at' => null, 'version' => 0])
            ->json();
        $this->patch("/api/customers/{$customer['id']}", ['name' => 'Acme Inc.', 'version' => 0])
            ->assertStatus(200)
            ->assertJsonContains(['version' => 1]);
        $this->delete("/api/customers/{$customer['id']}")->assertStatus(204);
        $this->get("/api/customers/{$customer['id']}")->assertStatus(404);
        $this->post("/api/customers/{$customer['id']}/restore")
            ->assertStatus(200)
            ->assertJsonContains(['name' => 'Acme Inc.', 'deleted_at' => null, 'version' => 3]);
        // The ErrorHandler answers 409 (ErrorHandlerTest).
        $this->expectException(StaleObjectException::class);
        $this->patch("/api/customers/{$customer['id']}", ['name' => 'Stale', 'version' => 0]);
    }

    public function testACustomerNeedsANameAndAValidEmail(): void
    {
        $this->signInAs(Role::Manager);

        $errors = $this->post('/api/customers', ['name' => '', 'email' => 'not an email'])->assertStatus(422)->json()['errors'];

        $this->assertEqualsCanonicalizing(['name', 'email'], array_keys($errors));
    }

    public function testClerksSearchCustomersButCantChangeThem(): void
    {
        $this->customer('Acme Ltd.');
        $this->customer('Globex');
        $deleted = $this->customer('Acme Deleted', deleted: true);
        $this->signInAs(Role::Clerk);

        $names = fn(array $filter): array => array_column($this->get('/api/customers', $filter)->assertStatus(200)->json()['items'], 'name');

        $this->assertSame(['Acme Ltd.'], $names(['q' => 'acme']));
        $this->assertSame(['Acme Deleted'], $names(['q' => 'acme', 'deleted' => 'true']));
        $this->post('/api/customers', ['name' => 'New'])->assertStatus(403);
        $this->post("/api/customers/$deleted->id/restore")->assertStatus(403);
    }
}
