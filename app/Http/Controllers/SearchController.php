<?php

namespace App\Http\Controllers;

use App\Models\Dokumen;
use App\Models\SuratKeputusan;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class SearchController extends Controller
{
    /**
     * Pencarian global Dokumen dan Surat Keputusan.
     */
    public function index(Request $request): JsonResponse
    {
        // Ambil kata pencarian dan batasi maksimal 100 karakter.
        $keyword = trim((string) $request->query('search', ''));
        $keyword = mb_substr($keyword, 0, 100);

        // Minimal 2 karakter.
        if (mb_strlen($keyword) < 2) {
            return response()->json([
                'results' => [],
                'total' => 0,
                'message' => 'Masukkan minimal 2 karakter.',
            ]);
        }

        $like = '%' . $keyword . '%';

        // =========================================
        // PENCARIAN DOKUMEN
        // =========================================

        $dokumen = Dokumen::query()
            ->where(function ($query) use ($like) {
                $query->where('judul', 'like', $like)
                    ->orWhere('nomor_dokumen', 'like', $like);
            })
            ->latest()
            ->limit(5)
            ->get();

        // =========================================
        // PENCARIAN SURAT KEPUTUSAN
        // =========================================

        $suratKeputusan = SuratKeputusan::query()
            ->where(function ($query) use ($like) {
                $query->where('judul', 'like', $like)
                    ->orWhere('nomor_sk', 'like', $like);
            })
            ->latest()
            ->limit(5)
            ->get();

        // =========================================
        // GABUNGKAN HASIL PENCARIAN
        // =========================================

        $results = [];

        foreach ($dokumen as $item) {
            $results[] = [
                'type' => 'Dokumen',
                'title' => $item->judul,
                'number' => $item->nomor_dokumen,
                'status' => $item->status,
                'url' => route('dokumen.show', $item->id),
            ];
        }

        foreach ($suratKeputusan as $item) {
            $results[] = [
                'type' => 'Surat Keputusan',
                'title' => $item->judul,
                'number' => $item->nomor_sk,
                'status' => $item->status,
                'url' => route('sk.show', $item->id),
            ];
        }

        // =========================================
        // RESPONSE JSON
        // =========================================

        return response()->json([
            'results' => $results,
            'total' => count($results),
        ]);
    }
}
