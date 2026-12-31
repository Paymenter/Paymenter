<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_index_and_show_include_the_assignee_and_preserve_the_foreign_key(): void
    {
        $this->authenticate(['admin.tickets.view', 'admin.users.view']);
        $assignee = User::factory()->create();
        $ticket = Ticket::factory()->create(['user_id' => User::factory(), 'assigned_to' => $assignee->id]);

        foreach (['tickets' => 'data.0', 'tickets/' . $ticket->id => 'data'] as $path => $data) {
            $this->getJson('/api/v1/admin/' . $path . '?include=assigned_to')
                ->assertOk()
                ->assertJsonPath($data . '.attributes.assigned_to', $assignee->id)
                ->assertJsonPath($data . '.relationships.assigned_to.data.type', 'users')
                ->assertJsonPath($data . '.relationships.assigned_to.data.id', (string) $assignee->id)
                ->assertJsonPath('included.0.id', (string) $assignee->id)
                ->assertJsonPath('included.0.attributes.email', $assignee->email);
        }
    }

    public function test_unassigned_tickets_have_a_null_assignee_relationship(): void
    {
        $this->authenticate(['admin.tickets.view', 'admin.users.view']);
        $ticket = Ticket::factory()->create(['user_id' => User::factory(), 'assigned_to' => null]);

        foreach (['tickets' => 'data.0', 'tickets/' . $ticket->id => 'data'] as $path => $data) {
            $this->getJson('/api/v1/admin/' . $path . '?include=assigned_to')
                ->assertOk()
                ->assertJsonPath($data . '.relationships.assigned_to', ['data' => null]);
        }
    }

    public function test_including_the_assignee_requires_users_view_permission(): void
    {
        $this->authenticate(['admin.tickets.view']);
        $ticket = Ticket::factory()->create(['user_id' => User::factory(), 'assigned_to' => User::factory()]);

        $this->getJson('/api/v1/admin/tickets?include=assigned_to')->assertBadRequest();
        $this->getJson('/api/v1/admin/tickets/' . $ticket->id . '?include=assigned_to')->assertBadRequest();
    }

    public function test_an_empty_body_include_cannot_bypass_ticket_user_permissions(): void
    {
        $this->authenticate(['admin.tickets.view']);
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['user_id' => $user->id]);

        foreach (['tickets' => 'data.0', 'tickets/' . $ticket->id => 'data'] as $path => $data) {
            $this->json('GET', '/api/v1/admin/' . $path . '?include=user', ['include' => ''])
                ->assertOk()
                ->assertJsonPath($data . '.id', (string) $ticket->id)
                ->assertJsonMissingPath($data . '.relationships.user')
                ->assertJsonMissing(['email' => $user->email]);
        }

        $this->json('GET', '/api/v1/admin/tickets', ['include' => 'user'])->assertBadRequest();
    }

    public function test_permitted_ticket_user_includes_follow_the_merged_request(): void
    {
        $this->authenticate(['admin.tickets.view', 'admin.tickets.update', 'admin.users.view']);
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['user_id' => $user->id]);
        $url = '/api/v1/admin/tickets/' . $ticket->id;

        $this->getJson($url . '?include=user')
            ->assertOk()
            ->assertJsonPath('data.relationships.user.data.id', (string) $user->id)
            ->assertJsonPath('included.0.attributes.email', $user->email);

        $this->patchJson($url . '?include=assigned_to', ['include' => 'user'])
            ->assertOk()
            ->assertJsonMissingPath('data.relationships.assigned_to')
            ->assertJsonPath('data.relationships.user.data.id', (string) $user->id)
            ->assertJsonPath('included.0.attributes.email', $user->email);
    }

    public function test_category_body_includes_preserve_nested_product_paths(): void
    {
        $this->authenticate(['admin.categories.view', 'admin.products.view']);
        $product = $this->createProduct()->product;

        $this->json('GET', '/api/v1/admin/categories/' . $product->category_id, ['include' => 'products.plans.prices'])
            ->assertOk()
            ->assertJsonPath('data.relationships.products.data.0.id', (string) $product->id)
            ->assertJsonFragment(['currency_code' => 'USD']);
    }

    public function test_tickets_and_ticket_messages_reject_currency_filters_and_sorts(): void
    {
        $this->authenticate(['admin.tickets.view', 'admin.ticket_messages.view']);

        foreach (['tickets', 'ticket-messages'] as $path) {
            $this->getJson('/api/v1/admin/' . $path . '?filter[currency_code]=USD')->assertBadRequest();
            $this->getJson('/api/v1/admin/' . $path . '?sort=currency_code')->assertBadRequest();
        }
    }

    public function test_hidden_false_excludes_hidden_products(): void
    {
        $this->authenticate(['admin.products.view']);
        $visible = Product::factory()->create(['hidden' => false]);
        Product::factory()->create(['hidden' => true]);

        $this->getJson('/api/v1/admin/products?filter[hidden]=false')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', (string) $visible->id);
    }

    public function test_hidden_filter_accepts_comma_separated_booleans(): void
    {
        $this->authenticate(['admin.products.view']);
        Product::factory()->create(['hidden' => false]);
        Product::factory()->create(['hidden' => true]);

        $this->getJson('/api/v1/admin/products?filter[hidden]=false,true')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_exact_filters_reject_nested_values(): void
    {
        $this->authenticate(['admin.tickets.view']);

        $this->getJson('/api/v1/admin/tickets?filter[id][][x]=1')->assertBadRequest();
    }

    public function test_ticket_id_filter_matches_only_the_requested_ids(): void
    {
        $this->authenticate(['admin.tickets.view']);
        $user = User::factory()->create();
        foreach ([1, 10, 21] as $id) {
            Ticket::factory()->create(['id' => $id, 'user_id' => $user->id]);
        }

        $this->getJson('/api/v1/admin/tickets?filter[id]=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', '1');

        $this->getJson('/api/v1/admin/tickets?filter[id]=1,21&sort=id')
            ->assertOk()
            ->assertJsonPath('data.*.id', ['1', '21']);
    }

    public function test_invoice_item_price_filter_matches_exactly(): void
    {
        $this->authenticate(['admin.invoice_items.view']);
        $invoice = Invoice::factory()->create(['user_id' => User::factory(), 'status' => Invoice::STATUS_DRAFT]);
        $item = InvoiceItem::factory()->create(['invoice_id' => $invoice->id, 'price' => 25]);
        InvoiceItem::factory()->create(['invoice_id' => $invoice->id, 'price' => 125]);

        $this->getJson('/api/v1/admin/invoice-items?filter[price]=25.00')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', (string) $item->id);
    }

    private function authenticate(array $permissions): void
    {
        $token = 'admin-query-test-token';

        ApiKey::create([
            'name' => 'Admin query test key',
            'permissions' => $permissions,
            'token' => hash('sha256', $token),
            'type' => 'admin',
            'enabled' => true,
        ]);

        $this->withToken($token);
    }
}
