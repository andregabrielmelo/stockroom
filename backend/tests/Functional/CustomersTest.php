<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\users\Role;
use tests\Support\ApiTestCase;
use tests\Support\DomainFixtures;
use yii\db\StaleObjectException;

/**
 * /api/v1/customers: managers keep the customers, clerks choose from them.
 */
final class CustomersTest extends ApiTestCase
{
    use DomainFixtures;

    public function testManagersCreateEditAndArchiveCustomers(): void
    {
        $this->signInAs(Role::Manager);

        $response = $this->post('/api/v1/customers', ['name' => ' Acme Ltd. ', 'email' => 'buyer@acme.test', 'document' => ''])
            ->assertStatus(201)
            ->assertJsonContains(['name' => 'Acme Ltd.', 'email' => 'buyer@acme.test', 'document' => null, 'archived' => false, 'version' => 0]);
        $customer = $response->json();
        $response->assertHeader('Location', "http://localhost/api/v1/customers/{$customer['id']}");
        $this->patch("/api/v1/customers/{$customer['id']}", ['archived' => true, 'version' => 0])
            ->assertStatus(200)
            ->assertJsonContains(['archived' => true, 'version' => 1]);
        $this->delete("/api/v1/customers/{$customer['id']}")->assertStatus(405);
        // The ErrorHandler answers 409 (ErrorHandlerTest).
        $this->expectException(StaleObjectException::class);
        $this->patch("/api/v1/customers/{$customer['id']}", ['name' => 'Stale', 'version' => 0]);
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
        $this->customer('Acme Archived', archived: true);
        $this->signInAs(Role::Clerk);

        $names = array_column($this->get('/api/v1/customers', ['q' => 'acme', 'archived' => 'false'])->assertStatus(200)->json()['items'], 'name');

        $this->assertSame(['Acme Ltd.'], $names);
        $this->post('/api/v1/customers', ['name' => 'New'])->assertStatus(403);
    }
}
