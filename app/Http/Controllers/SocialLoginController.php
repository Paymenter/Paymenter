<?php

namespace App\Http\Controllers;

use App\Actions\Auth\Login;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GithubProvider;
use Laravel\Socialite\Two\GoogleProvider;
use SocialiteProviders\Discord\Provider as DiscordProvider;

class SocialLoginController extends Controller
{
    protected $discord_driver;

    protected $github_driver;

    protected $google_driver;

    public function __construct()
    {
        $this->discord_driver = Socialite::buildProvider(DiscordProvider::class, [
            'client_id' => config('settings.oauth_discord_client_id'),
            'client_secret' => config('settings.oauth_discord_client_secret'),
            'redirect' => '/oauth/discord/callback',
        ]);

        $this->github_driver = Socialite::buildProvider(GithubProvider::class, [
            'client_id' => config('settings.oauth_github_client_id'),
            'client_secret' => config('settings.oauth_github_client_secret'),
            'redirect' => '/oauth/github/callback',
        ]);

        $this->google_driver = Socialite::buildProvider(GoogleProvider::class, [
            'client_id' => config('settings.oauth_google_client_id'),
            'client_secret' => config('settings.oauth_google_client_secret'),
            'redirect' => '/oauth/google/callback',
        ]);
    }

    public function redirect($provider)
    {
        if (!config("settings.oauth_$provider")) {
            abort(404);
        }

        return match ($provider) {
            'discord' => $this->discord_driver->scopes(['email'])->redirect(),
            'github' => $this->github_driver->scopes(['user:email'])->redirect(),
            'google' => $this->google_driver->scopes(['email'])->redirect(),
            default => abort(404)
        };
    }

    public function handle($provider)
    {
        $action = new Login;
        if ($provider == 'discord') {
            $oauth_user = $this->discord_driver->user();

            if ($oauth_user->user['verified'] == false) {
                return redirect()->route('login')->with('error', __('auth.oauth.unverified_discord_account'));
            }

            return $this->findUserAndLogin($oauth_user->email);
        } elseif ($provider == 'google') {
            $oauth_user = $this->google_driver->user();

            if (!$oauth_user->user['email_verified']) {
                return redirect()->route('login')->with('error', __('auth.oauth.unverified_google_account'));
            }

            return $this->findUserAndLogin($oauth_user->email);
        } elseif ($provider == 'github') {
            $oauth_user = $this->github_driver->user();

            return $this->findUserAndLogin($this->github_driver->user()->email);
        } else {
            return redirect()->route('login');
        }
    }

    private function findUserAndLogin(string $email): RedirectResponse
    {
        $user = User::where('email', $email)->first();

        if (!$user) {
            return redirect()->route('register')->with('error', __('auth.oauth.account_not_registered'));
        }

        if (!$user->email_verified_at) {
            $this->claimUnverifiedAccount($user);
        }

        if ($user->tfa_secret) {
            Session::put('2fa', [
                'user_id' => $user->id,
                'remember' => true,
                'expires' => now()->addMinutes(5),
            ]);

            return redirect()->route('2fa');
        }

        (new Login)->execute($user, true);

        return redirect()->route('home');
    }

    /**
     * Anyone can register an address they don't own and wait for its owner to sign in with a provider.
     * The provider has now proven who owns the address, so drop every way the earlier registrant could still get in.
     */
    private function claimUnverifiedAccount(User $user): void
    {
        $user->forceFill([
            'password' => Hash::make(Str::password(32)),
            'tfa_secret' => null,
            'email_verified_at' => now(),
        ])->save();

        $user->sessions()->delete();
        $user->passkeys()->delete();
        $user->tokens()->update(['revoked' => true]);
    }
}
