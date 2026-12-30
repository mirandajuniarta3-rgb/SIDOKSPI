<?php

namespace App\Http\Controllers;

use App\Services\GoogleDrive\GoogleDriveClientService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class GoogleDriveAuthController extends Controller
{
    public function __construct(
        private GoogleDriveClientService $clientService
    ) {}

    public function redirect(Request $request)
    {
        abort_unless(app()->environment('local', 'production'), 403);

        $state = Str::random(64);

        $request->session()->put('google_drive_oauth', [
            'state' => $state,
            'user_id' => $request->user()->id,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->away(
            $this->clientService->createAuthorizationUrl($state)
        );
    }

    public function callback(Request $request)
    {
        abort_unless(app()->environment('local', 'production'), 403);

        $oauth = $request->session()->pull('google_drive_oauth');
        $receivedState = $request->query('state');

        if (
            !is_array($oauth) ||
            !is_string($receivedState) ||
            !hash_equals($oauth['state'], $receivedState) ||
            $oauth['user_id'] !== $request->user()->id ||
            now()->timestamp >= $oauth['expires_at']
        ) {
            return response(
                'OAuth state tidak valid atau sudah kedaluwarsa.',
                403
            );
        }

        if ($request->has('error')) {
            return response(
                'Autentikasi Google Drive dibatalkan atau ditolak.',
                400
            );
        }

        $code = $request->query('code');

        if (!is_string($code) || blank($code)) {
            return response(
                'Authorization code tidak tersedia.',
                400
            );
        }

        try {
            $token = $this->clientService
                ->exchangeAuthorizationCode($code);

            if (empty($token['refresh_token'])) {
                return response(
                    'Google tidak memberikan refresh token.',
                    422
                );
            }

            $saved = Storage::disk('google-drive-credentials')->put(
                'oauth-token.enc',
                Crypt::encryptString($token['refresh_token'])
            );

            if (!$saved) {
                return response(
                    'Gagal menyimpan refresh token.',
                    500
                );
            }

            return response(
                'Autentikasi Google Drive berhasil. Refresh token telah disimpan secara terenkripsi.'
            )->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            return response(
                'Autentikasi Google Drive gagal. Periksa konfigurasi OAuth.',
                500
            );
        }
    }
}
