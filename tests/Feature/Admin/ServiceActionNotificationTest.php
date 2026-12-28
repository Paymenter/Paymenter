<?php

namespace Tests\Feature\Admin;

use App\Admin\Resources\ServiceResource\Pages\EditService;
use App\Models\Notification;
use App\Models\NotificationTemplate;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ServiceActionNotificationTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([1, ['Terminated template']])]
    #[TestWith([0, []])]
    public function test_terminate_server_only_notifies_the_customer_on_success(int $result, array $expected): void
    {
        Http::fake(['https://panel.example.com/json-api/removeacct*' => Http::response(['metadata' => ['result' => $result]])]);

        $server = Server::create(['name' => 'Panel', 'extension' => 'CPanel', 'type' => 'server', 'enabled' => true]);
        $server->settings()->create(['key' => 'host', 'value' => 'https://panel.example.com', 'type' => 'string']);
        $server->settings()->create(['key' => 'username', 'value' => 'admin', 'type' => 'string']);
        $server->settings()->create(['key' => 'apikey', 'value' => 'key', 'type' => 'string']);

        $product = $this->createProduct(['server_id' => $server->id]);
        $service = Service::factory()->create([
            'user_id' => User::factory()->create()->id,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
            'status' => Service::STATUS_ACTIVE,
            'quantity' => 1,
        ]);
        $service->properties()->create(['key' => 'cpanel_username', 'name' => 'Username', 'value' => 'customer']);

        $this->actingAs(User::factory()->create(['role_id' => 1]));
        Filament::setCurrentPanel('admin');

        NotificationTemplate::where('key', 'server_terminated')->update(['in_app_title' => 'Terminated template']);
        Livewire::test(EditService::class, ['record' => $service->getRouteKey()])
            ->callAction('changeStatus', ['action' => 'terminate', 'sendNotification' => true])
            ->assertHasNoActionErrors();

        $this->assertSame($expected, Notification::where('user_id', $service->user_id)->pluck('title')->all());
    }
}
