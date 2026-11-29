<?php

namespace App\Services\Google;

use App\Models\User;
use Google\Client;
use RuntimeException;

/**
 * Membuat Google\Client untuk login OAuth dan untuk memanggil API atas nama
 * user yang login. Refresh token disimpan terenkripsi di tabel users.
 */
class GoogleClientFactory
{
    public function base(): Client
    {
        $cfg = config('services.google');
        if (empty($cfg['client_id']) || empty($cfg['client_secret'])) {
            throw new RuntimeException('GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET belum diisi di file .env.');
        }

        $client = new Client();
        $client->setApplicationName(config('app.name'));
        $client->setClientId($cfg['client_id']);
        $client->setClientSecret($cfg['client_secret']);
        $client->setRedirectUri($cfg['redirect']);
        $client->setScopes($cfg['scopes']);
        $client->setAccessType('offline');
        $client->setIncludeGrantedScopes(true);

        return $client;
    }

    /** Client dengan token milik user; token diperbarui otomatis bila kedaluwarsa. */
    public function forUser(User $user): Client
    {
        $token = $user->google_token;
        if (empty($token)) {
            throw new GoogleNotConnectedException('Akun Google belum terhubung. Silakan login ulang dengan Google.');
        }

        $client = $this->base();
        $client->setAccessToken($token);

        if ($client->isAccessTokenExpired()) {
            $refresh = $client->getRefreshToken() ?: ($token['refresh_token'] ?? null);
            if (! $refresh) {
                throw new GoogleNotConnectedException('Refresh token Google tidak ada. Silakan login ulang dengan Google.');
            }
            $baru = $client->fetchAccessTokenWithRefreshToken($refresh);
            if (isset($baru['error'])) {
                throw new GoogleNotConnectedException('Gagal memperbarui token Google ('.$baru['error'].'). Silakan login ulang.');
            }
            $baru['refresh_token'] = $baru['refresh_token'] ?? $refresh;
            $user->forceFill(['google_token' => $baru])->save();
            $client->setAccessToken($baru);
        }

        return $client;
    }
}
