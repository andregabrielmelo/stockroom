<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\users\enums\Role;
use tests\Support\ApiTestCase;
use tests\Support\DomainFixtures;
use yii\db\StaleObjectException;

/**
 * /api/v1/customers: managers keep the customers, clerks choose from them. Deleting one keeps it
 * (soft delete), and restoring needs customers:restore.
 */
final class CustomersTest extends ApiTestCase
{
    use DomainFixtures;

    public function testManagersCreateEditAndDeleteCustomers(): void
    {
        $this->signInAs(Role::Manager);

        $response = $this->post('/api/v1/customers', ['name' => ' Acme Ltd. ', 'email' => 'buyer@acme.test', 'document' => ''])
            ->assertStatus(201)
            ->assertJsonContains(['name' => 'Acme Ltd.', 'email' => 'buyer@acme.test', 'document' => null, 'deleted_at' => null, 'version' => 0]);
        $customer = $response->json();
        $response->assertHeader('Location', "http://localhost/api/v1/customers/{$customer['id']}");
        $this->patch("/api/v1/customers/{$customer['id']}", ['name' => 'Acme', 'version' => 0])
            ->assertStatus(200)
            ->assertJsonContains(['name' => 'Acme', 'version' => 1]);
        // The ErrorHandler answers 409 (ErrorHandlerTest).
        $this->expectException(StaleObjectException::class);
        $this->patch("/api/v1/customers/{$customer['id']}", ['name' => 'Stale', 'version' => 0]);
    }

    public function testADeletedCustomerIsKeptAndCanBeRestored(): void
    {
        $customer = $this->customer();
        $this->signInAs(Role::Manager);

        $this->delete("/api/v1/customers/$customer->id")->assertStatus(204);
        $deleted = $this->get("/api/v1/customers/$customer->id")->assertStatus(200)->json();
        $this->assertIsString($deleted['deleted_at']);
        $this->assertSame(1, $deleted['version']);
        // Deleting it again changes nothing.
        $this->delete("/api/v1/customers/$customer->id")->assertStatus(204);
        $this->assertSame($deleted, $this->get("/api/v1/customers/$customer->id")->json());

        $restored = $this->post("/api/v1/customers/$customer->id/restore")->assertStatus(200)->json();
        $this->assertNull($restored['deleted_at']);
        $this->assertSame(2, $restored['version']);
        $this->assertSame(2, $this->post("/api/v1/customers/$customer->id/restore")->assertStatus(200)->json()['version']);
    }

    public function testRestoringNeedsItsOwnPermission(): void
    {
        $customer = $this->customer(deleted: true);

        $this->signInWith('customers:read', 'customers:write');
        $this->post("/api/v1/customers/$customer->id/restore")->assertStatus(403);
        $this->signInAs(Role::Clerk);
        $this->post("/api/v1/customers/$customer->id/restore")->assertStatus(403);
        $this->delete("/api/v1/customers/$customer->id")->assertStatus(403);
        $this->signInWith('customers:restore');
        $this->post("/api/v1/customers/$customer->id/restore")->assertStatus(200);
    }

    public function testACustomerNeedsANameAndAValidEmail(): void
    {
        $this->signInAs(Role::Manager);

        $errors = $this->post('/api/v1/customers', ['name' => '', 'email' => 'not an email'])->assertStatus(422)->json()['errors'];

        $this->assertEqualsCanonicalizing(['name', 'email'], array_keys($errors));
    }

    public function testClerksSearchCustomersButCantChangeThem(): void
    {
        $this->customer('Acme Ltd.');
        $this->customer('Globex');
        $this->customer('Acme Deleted', deleted: true);
        $this->customer('Padaria São João');
        $this->signInAs(Role::Clerk);

        $names = fn(array $query): array => array_column($this->get('/api/v1/customers', ['q' => 'acme', ...$query])->assertStatus(200)->json()['items'], 'name');

        $this->assertSame(['Acme Ltd.'], $names([]));
        $this->assertSame(['Acme Ltd.'], $names(['deleted' => 'false']));
        $this->assertSame(['Acme Deleted'], $names(['deleted' => 'true']));
        // Accents don't matter: Brazilian names are typed without them as often as with.
        $this->assertSame(['Padaria São João'], $names(['q' => 'sao joao']));
        $this->assertArrayHasKey('deleted', $this->get('/api/v1/customers', ['deleted' => '1'])->assertStatus(422)->json()['errors']);
        $this->post('/api/v1/customers', ['name' => 'New'])->assertStatus(403);
    }
}
