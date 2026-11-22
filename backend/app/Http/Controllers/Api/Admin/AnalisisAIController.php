<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\GeminiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnalisisAIController extends Controller
{
    // Mengambil hasil AI Summary terakhir
    public function index()
    {
        $summary = DB::table('ai_summaries')
            ->orderByDesc('created_at')
            ->first();

        if (!$summary) {
            return response()->json([
                'status' => 'success',
                'message' => 'Belum ada hasil AI Summary.',
                'data' => null,
            ]);
        }

        $summary->summary = json_decode(
            $summary->summary,
            true
        );

        return response()->json([
            'status' => 'success',
            'data' => $summary,
        ]);
    }

    // Membuat AI Summary baru
    public function generate(Request $request, GeminiService $gemini)
    {
        // Memberikan waktu eksekusi maksimal 180 detik
        set_time_limit(180);

        $validated = $request->validate([
            'period_days' => 'required|integer|in:7,30',
        ]);

        try {
            $periodDays = (int) $validated['period_days'];

            $dateTo = Carbon::now();
            $dateFrom = Carbon::now()->subDays($periodDays);

            // Fungsi untuk menyamarkan email dan nomor telepon
            $sanitizeText = static function ($value) {
                $text = (string) ($value ?? '');

                // Menyamarkan email
                $text = preg_replace(
                    '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
                    '[EMAIL DISEMBUNYIKAN]',
                    $text
                );

                // Menyamarkan nomor telepon
                $text = preg_replace(
                    '/(?:\+?62|0)[0-9\s\-]{8,15}/',
                    '[NOMOR DISEMBUNYIKAN]',
                    $text
                );

                return $text;
            };

            // Mengambil seluruh laporan dalam periode analisis
            // LEFT JOIN digunakan agar laporan tanpa kategori tetap diambil
            $reports = DB::table('complaints')
                ->leftJoin(
                    'complaint_categories',
                    'complaints.category_id',
                    '=',
                    'complaint_categories.id'
                )
                ->whereBetween('complaints.created_at', [
                    $dateFrom->copy()->startOfDay(),
                    $dateTo->copy()->endOfDay(),
                ])
                ->select(
                    'complaints.id as complaint_id',
                    'complaints.category_id',
                    'complaint_categories.name as category_name',
                    'complaints.title',
                    'complaints.description',
                    'complaints.address_note',
                    'complaints.latitude',
                    'complaints.longitude',
                    'complaints.created_at',
                    'complaints.status'
                )
                // Mengutamakan laporan terbaru
                ->orderByDesc('complaints.created_at')
                // Batas pengambilan data
                ->limit(500)
                ->get();

            // Memeriksa apakah terdapat laporan dalam periode tersebut
            if ($reports->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Belum ada laporan pada periode ini.',
                ], 404);
            }

            // Menghitung jumlah laporan tanpa kategori
            $uncategorizedCount = $reports->whereNull(
                'category_id'
            )->count();

            // Mengelompokkan laporan berdasarkan ID kategori
            $groupedReports = $reports->groupBy('category_id');

            $analysisData = [];

            foreach ($groupedReports as $categoryId => $items) {
                $firstReport = $items->first();

                // Jika category_id kosong, masukkan ke kelompok khusus
                $categoryName = $firstReport->category_name
                    ?? 'Belum Dikategorikan';

                $analysisData[] = [
                    'category_id' => $categoryId,
                    'kategori' => $categoryName,
                    'jumlah_laporan' => $items->count(),

                    'laporan' => $items->map(function ($item) use ($sanitizeText) {
                        return [
                            'id_laporan' => $item->complaint_id,

                            'judul' => $sanitizeText(
                                $item->title
                            ),

                            'deskripsi' => $sanitizeText(
                                $item->description
                            ),

                            'lokasi' => $sanitizeText(
                                $item->address_note
                            ),

                            'latitude' => $item->latitude,
                            'longitude' => $item->longitude,

                            'tanggal' => $item->created_at,
                            'status' => $item->status,
                        ];
                    })->values()->all(),
                ];
            }

            // Mengirim data laporan ke Gemini
            $aiResult = $gemini->generateSummary([
                'periode' => $periodDays . ' hari',
                'tanggal_mulai' => $dateFrom->toDateString(),
                'tanggal_selesai' => $dateTo->toDateString(),

                'total_laporan' => $reports->count(),

                'total_laporan_tanpa_kategori' => $uncategorizedCount,

                'data_kategori' => $analysisData,
            ]);

            // Menyimpan hasil analisis ke PostgreSQL
            $summaryId = (string) Str::uuid();

            DB::table('ai_summaries')->insert([
                'id' => $summaryId,
                'period_days' => $periodDays,
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
                'total_reports' => $reports->count(),

                'summary' => json_encode(
                    $aiResult,
                    JSON_UNESCAPED_UNICODE
                ),

                'model' => config('services.gemini.model'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'AI Summary berhasil dibuat.',
                'data' => [
                    'id' => $summaryId,
                    'period_days' => $periodDays,
                    'total_reports' => $reports->count(),
                    'summary' => $aiResult,
                ],
            ]);

        } catch (Throwable $e) {
            Log::error('AI Summary gagal dibuat', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membuat AI Summary.',
                'detail' => config('app.debug')
                    ? $e->getMessage()
                    : null,
            ], 500);
        }
    }
}
