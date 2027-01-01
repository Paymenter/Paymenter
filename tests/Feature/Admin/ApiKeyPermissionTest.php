<?php

namespace Tests\Feature\Admin;

use App\Admin\Resources\ApiResource\Pages\ManageApis;
use App\Models\ApiKey;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ApiKeyPermissionTest extends TestCase
{
    use RefreshDatabase;

    private function limitedAdmin(): User
    {
        $role = Role::create([
            'name' => 'API key manager',
            'permissions' => ['admin.api_keys.viewAny', 'admin.api_keys.create', 'admin.api_keys.update', 'admin.api_keys.delete'],
        ]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function apiKey(?User $owner): string
    {
        ApiKey::create([
            'name' => 'Test key',
            'permissions' => ['admin.users.view'],
            'token' => hash('sha256', 'api-key-permission-test'),
            'type' => 'admin',
            'user_id' => $owner?->id,
            'enabled' => true,
        ]);

        return 'api-key-permission-test';
    }

    public function test_only_full_admins_can_create_or_edit_api_keys(): void
    {
        $limited = $this->limitedAdmin();
        $key = ApiKey::create(['name' => 'Existing', 'token' => hash('sha256', 'x'), 'type' => 'admin']);

        $this->assertFalse($limited->can('create', ApiKey::class));
        $this->assertFalse($limited->can('update', $key));
        $this->assertTrue($limited->can('delete', $key));

        $admin = User::factory()->create(['role_id' => 1]);
        $this->assertTrue($admin->can('create', ApiKey::class));
        $this->assertTrue($admin->can('update', $key));
    }

    public function test_created_key_records_its_creator(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(ManageApis::class)
            ->callAction('create', data: ['name' => 'Integration', 'permissions' => ['admin.users.view']])
            ->assertHasNoActionErrors();

        $this->assertSame($admin->id, ApiKey::where('name', 'Integration')->value('user_id'));
    }

    public function test_key_stops_working_when_its_creator_loses_full_access(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);
        $token = $this->apiKey($admin);

        $this->withToken($token)->getJson('/api/v1/admin/users')->assertOk();

        $admin->update(['role_id' => $this->limitedAdmin()->role_id]);
        $this->withToken($token)->getJson('/api/v1/admin/users')->assertForbidden();

        $admin->update(['role_id' => null]);
        $this->withToken($token)->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_keys_without_a_recorded_creator_keep_working(): void
    {
        $token = $this->apiKey(null);

        $this->withToken($token)->getJson('/api/v1/admin/users')->assertOk();
    }
}
