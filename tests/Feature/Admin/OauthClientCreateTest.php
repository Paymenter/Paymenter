<?php

namespace Tests\Feature\Admin;

use App\Admin\Resources\OauthClientResource\Pages\CreateOauthClient;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use Tests\TestCase;

class OauthClientCreateTest extends TestCase
{
    use RefreshDatabase;

    private string $keyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->keyPath = sys_get_temp_dir() . '/paymenter-oauth-keys-' . uniqid();
        File::ensureDirectoryExists($this->keyPath);
        Passport::loadKeysFrom($this->keyPath);

        $this->actingAs(User::factory()->create(['role_id' => 1]));
        Filament::setCurrentPanel('admin');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->keyPath);
        Passport::$keyPath = null;

        parent::tearDown();
    }

    private function createClient(): void
    {
        Livewire::test(CreateOauthClient::class)
            ->fillForm([
                'name' => 'Test Client',
                'redirect' => ['https://example.com/callback'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('oauth_clients', ['name' => 'Test Client']);
    }

    public function test_client_is_created_without_key_files_when_keys_are_configured(): void
    {
        config([
            'passport.private_key' => 'private-key',
            'passport.public_key' => 'public-key',
        ]);

        $this->createClient();

        $this->assertFileDoesNotExist(Passport::keyPath('oauth-private.key'));
        $this->assertFileDoesNotExist(Passport::keyPath('oauth-public.key'));
    }

    public function test_missing_key_files_are_generated(): void
    {
        $this->createClient();

        $this->assertFileExists(Passport::keyPath('oauth-private.key'));
        $this->assertFileExists(Passport::keyPath('oauth-public.key'));
    }
}
