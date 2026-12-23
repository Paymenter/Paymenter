<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GithubProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class SocialLoginUnverifiedAccountTest extends TestCase
{
    use RefreshDatabase;

    private function signInWithGithub(string $email): TestResponse
    {
        $provider = Mockery::mock(GithubProvider::class);
        $provider->shouldReceive('user')->andReturn((new SocialiteUser)->map(['email' => $email]));
        Socialite::shouldReceive('buildProvider')->andReturn($provider);

        return $this->get('/oauth/github/callback?code=abc&state=xyz');
    }

    public function test_signing_in_claims_an_account_someone_else_registered_first(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'email_verified_at' => null,
            'password' => Hash::make('squatter-password'),
            'tfa_secret' => 'SQUATTERSECRET',
        ]);
        $squatterSession = UserSession::create(['user_id' => $user->id, 'ip_address' => '203.0.113.5', 'user_agent' => 'squatter', 'last_activity' => now()]);
        DB::table('passkeys')->insert(['user_id' => $user->id, 'name' => 'squatter', 'credential_id' => 'cred', 'credential' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Test', ['https://example.com/callback']);
        $token = $user->tokens()->create(['id' => 'squatter-token', 'name' => 'squatter', 'revoked' => false, 'client_id' => $client->id]);

        $this->signInWithGithub('owner@example.com')->assertRedirect(route('home'));

        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->tfa_secret);
        $this->assertFalse(Hash::check('squatter-password', $user->password));
        $this->assertModelMissing($squatterSession);
        $this->assertSame(0, DB::table('passkeys')->where('user_id', $user->id)->count());
        $this->assertTrue((bool) $token->fresh()->revoked);
    }

    public function test_verified_accounts_are_left_alone(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('own-password'),
            'tfa_secret' => 'OWNSECRET',
        ]);

        $this->signInWithGithub('owner@example.com')->assertRedirect(route('2fa'));

        $user->refresh();
        $this->assertTrue(Hash::check('own-password', $user->password));
        $this->assertSame('OWNSECRET', $user->tfa_secret);
    }
}
