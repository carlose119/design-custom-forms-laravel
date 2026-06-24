<?php

namespace App\Http\Controllers;

use App\Models\SocialiteProvider;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class SocialiteController extends Controller
{
    protected array $providers = ['google', 'microsoft'];

    public function redirect(string $provider): RedirectResponse
    {
        $this->ensureValidProvider($provider);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(string $provider): RedirectResponse
    {
        $this->ensureValidProvider($provider);

        $socialiteUser = Socialite::driver($provider)->user();

        $providerRecord = SocialiteProvider::updateOrCreate(
            [
                'provider' => $provider,
                'provider_id' => $socialiteUser->getId(),
            ],
            [
                'provider_token' => $socialiteUser->getToken(),
                'provider_refresh_token' => $socialiteUser->getRefreshToken(),
            ]
        );

        $user = $providerRecord->user ?? User::firstOrCreate(
            ['email' => $socialiteUser->getEmail()],
            [
                'name' => $socialiteUser->getName(),
                'password' => '',
                'email_verified_at' => now(),
            ]
        );

        $providerRecord->update(['user_id' => $user->id]);

        Auth::login($user);

        return redirect()->intended(route('filament.admin.pages.dashboard'));
    }

    protected function ensureValidProvider(string $provider): void
    {
        abort_unless(in_array($provider, $this->providers), 404);
    }
}
