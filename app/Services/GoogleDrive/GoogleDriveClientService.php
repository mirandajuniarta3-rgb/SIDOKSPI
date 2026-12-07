<?php

namespace App\Services\GoogleDrive;

use Google\Client;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class GoogleDriveClientService
{
    public function createClient(): Client
    {
        $clientId = config('google-drive.client_id');
        $clientSecret = config('google-drive.client_secret');
        $redirectUri = config('google-drive.redirect_uri');

        if (blank($clientId) || blank($clientSecret) || blank($redirectUri)) {
            throw new RuntimeException(
                'Konfigurasi Google Drive belum lengkap.'
            );
        }

        $client = new Client();

        $client->setApplicationName(config('app.name', 'SIDOKSPI'));
        $client->setClientId($clientId);
        $client->setClientSecret($clientSecret);
        $client->setRedirectUri($redirectUri);
        $client->setScopes(config('google-drive.scopes', []));
        $client->setAccessType('offline');
        $client->setPrompt('consent');

        return $client;
    }

    public function createAuthorizationUrl(string $state): string
    {
        $client = $this->createClient();

        $client->setState($state);

        return $client->createAuthUrl();
    }

    public function exchangeAuthorizationCode(string $code): array
    {
        $client = $this->createClient();

        $token = $client->fetchAccessTokenWithAuthCode($code);

        if (isset($token['error']) || empty($token['access_token'])) {
            throw new RuntimeException(
                'Gagal mendapatkan access token Google Drive.'
            );
        }

        return $token;
    }

    public function getRefreshToken(): string
    {
        $refreshToken = config('google-drive.refresh_token');

        if (filled($refreshToken)) {
            return $refreshToken;
        }

        $disk = Storage::disk('google-drive-credentials');

        if (!$disk->exists('oauth-token.enc')) {
            throw new RuntimeException(
                'Refresh token Google Drive belum tersedia.'
            );
        }

        $refreshToken = Crypt::decryptString(
            $disk->get('oauth-token.enc')
        );

        if (blank($refreshToken)) {
            throw new RuntimeException(
                'Refresh token Google Drive tidak valid.'
            );
        }

        return $refreshToken;
    }

    public function getAuthenticatedClient(): Client
    {
        $client = $this->createClient();

        $token = $client->fetchAccessTokenWithRefreshToken(
            $this->getRefreshToken()
        );

        if (isset($token['error']) || empty($token['access_token'])) {
            throw new RuntimeException(
                'Gagal memperbarui access token Google Drive.'
            );
        }

        $client->setAccessToken($token);

        return $client;
    }
}
