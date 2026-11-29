<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Google\GoogleClientFactory;
use Google\Service\Oauth2;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AuthController extends Controller
{
    public function __construct(private GoogleClientFactory $google)
    {
    }

    public function login(): View
    {
        return view('auth.login', [
            'configured' => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
            'allowed' => config('services.google.allowed_emails'),
        ]);
    }

    public function redirect(Request $request): RedirectResponse
    {
        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        $client = $this->google->base();
        $client->setState($state);
        // Selalu minta persetujuan agar Google mengirim refresh token.
        $client->setPrompt('consent select_account');
        $email = config('services.google.allowed_emails')[0] ?? null;
        if ($email) {
            $client->setLoginHint($email);
        }

        return redirect()->away($client->createAuthUrl());
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()->route('login')->with('error', 'Login Google dibatalkan: '.$request->query('error'));
        }

        $state = $request->session()->pull('google_oauth_state');
        if (! $state || ! hash_equals($state, (string) $request->query('state'))) {
            return redirect()->route('login')->with('error', 'Sesi login kedaluwarsa. Silakan coba lagi.');
        }

        try {
            $client = $this->google->base();
            $token = $client->fetchAccessTokenWithAuthCode((string) $request->query('code'));
            if (isset($token['error'])) {
                throw new \RuntimeException($token['error_description'] ?? $token['error']);
            }
            $client->setAccessToken($token);
            $info = (new Oauth2($client))->userinfo->get();
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('login')->with('error', 'Gagal login Google: '.$e->getMessage());
        }

        $email = strtolower((string) $info->getEmail());
        $allowed = array_map('strtolower', config('services.google.allowed_emails'));
        if ($allowed && ! in_array($email, $allowed, true)) {
            return redirect()->route('login')->with('error', "Akun {$email} tidak diizinkan. Login dengan ".implode(' / ', $allowed).'.');
        }

        $user = User::firstOrNew(['email' => $email]);
        // Pertahankan refresh token lama bila Google tidak mengirim yang baru.
        if (empty($token['refresh_token']) && ! empty($user->google_token['refresh_token'] ?? null)) {
            $token['refresh_token'] = $user->google_token['refresh_token'];
        }
        $user->fill([
            'name' => $info->getName() ?: $email,
            'google_id' => $info->getId(),
            'avatar' => $info->getPicture(),
            'google_token' => $token,
        ])->save();

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
