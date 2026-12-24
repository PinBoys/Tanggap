<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ComplaintCrudController extends Controller
{
    /**
     * Mengubah path relatif Supabase Storage menjadi signed URL.
     * Format path yang tersimpan, misalnya:
     * pengaduan_images/nama-file.jpg
     */
    private function getSupabaseImageUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        // URL penuh tidak perlu diproses lagi.
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        $path = str_replace('\\', '/', trim($path));
        $path = preg_replace('#^/?storage/#', '', $path);
        $path = ltrim($path, '/');

        try {
            $disk = Storage::disk('supabase');

            if (!$disk->exists($path)) {
                Log::warning('FOTO TIDAK DITEMUKAN DI SUPABASE', [
                    'path' => $path,
                ]);

                return null;
            }

            return $disk->temporaryUrl($path, now()->addMinutes(60));
        } catch (\Throwable $e) {
            Log::error('GAGAL MEMBUAT URL FOTO SUPABASE', [
                'path' => $path,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Membuat ekspresi geometri PostGIS dari koordinat.
     * ST_MakePoint menggunakan urutan longitude, latitude.
     */
    private function makePointExpression($longitude, $latitude)
    {
        $longitude = json_encode((float) $longitude);
        $latitude = json_encode((float) $latitude);

        return DB::raw(
            "ST_SetSRID(ST_MakePoint({$longitude}, {$latitude}), 4326)"
        );
    }

    // 1. GET: Menampilkan seluruh pengaduan.
    public function index()
    {
        try {
            $complaints = DB::table('complaints')
                ->orderByDesc('created_at')
                ->paginate(10);

            return response()->json([
                'status' => 'success',
                'message' => 'Daftar pengaduan berhasil diambil.',
                'data' => $complaints,
            ], 200);
        } catch (\Throwable $e) {
            Log::error('ADMIN COMPLAINT INDEX ERROR', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil daftar pengaduan.',
            ], 500);
        }
    }

    // 2. GET BY ID: Menampilkan detail lengkap pengaduan untuk Admin.
    public function show(string $id)
    {
        try {
            $complaint = DB::table('complaints')
                ->where('id', $id)
                ->first();

            if (!$complaint) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Pengaduan tidak ditemukan.',
                ], 404);
            }

            // Tabel priority_scores sesuai struktur database production.
            $priority = DB::table('priority_scores')
                ->where('complaint_id', $complaint->id)
                ->first();

            // Pemetaan angka kriteria ke label yang digunakan aplikasi.
            $mapDampak = [
                1 => 'Aman',
                2 => 'Gangguan Kecil',
                3 => 'Resiko Luka',
                4 => 'Sangat Berbahaya',
                5 => 'Gawat Darurat',
            ];

            $mapSensitivitas = [
                1 => 'Stabil',
                2 => 'Lambat',
                3 => 'Sedang',
                4 => 'Cepat',
                5 => 'Detik Ini',
            ];

            $mapAlternatif = [
                1 => 'Banyak Pilihan',
                2 => 'Ada Pilihan',
                3 => 'Sulit',
                4 => 'Hampir Buntu',
                5 => 'Total Terisolasi',
            ];

            $mapCakupan = [
                1 => 'Pribadi',
                2 => 'Tetangga',
                3 => 'Lingkungan',
                4 => 'Wilayah Luas',
                5 => 'Sangat Luas',
            ];

            $dampak = $priority
                ? ($mapDampak[(int) $priority->safety_impact] ?? '-')
                : '-';

            $sensitivitas = $priority
                ? ($mapSensitivitas[(int) $priority->time_sensitivity] ?? '-')
                : '-';

            $alternatif = $priority
                ? ($mapAlternatif[(int) $priority->alternative_availability] ?? '-')
                : '-';

            $cakupan = $priority
                ? ($mapCakupan[(int) $priority->population_coverage] ?? '-')
                : '-';

            // Mengambil dan menandatangani URL foto bukti warga.
            $attachmentPaths = DB::table('attachments')
                ->where('complaint_id', $complaint->id)
                ->orderBy('created_at')
                ->pluck('file_url');

            $attachments = $attachmentPaths
                ->map(fn ($path) => $this->getSupabaseImageUrl($path))
                ->filter()
                ->values();

            // Mengambil riwayat tindak lanjut Admin.
            $actions = DB::table('complaint_actions')
                ->where('complaint_id', $complaint->id)
                ->orderByDesc('created_at')
                ->get();

            $riwayatTindakLanjut = [];

            foreach ($actions as $action) {
                $actionPhotoPaths = DB::table('action_attachments')
                    ->where('action_id', $action->id)
                    ->orderBy('created_at')
                    ->pluck('file_url');

                $actionPhotos = $actionPhotoPaths
                    ->map(fn ($path) => $this->getSupabaseImageUrl($path))
                    ->filter()
                    ->values();

                $riwayatTindakLanjut[] = [
                    'id' => $action->id,
                    'status' => $action->status_changed_to,
                    'catatan' => $action->notes,
                    'tanggal' => $action->created_at
                        ? date('d M Y, H:i', strtotime($action->created_at))
                        : null,
                    'foto_bukti' => $actionPhotos,
                ];
            }

            // Review warga jika tersedia.
            $review = DB::table('complaint_reviews')
                ->where('complaint_id', $complaint->id)
                ->orderByDesc('created_at')
                ->select('rating', 'comment', 'created_at')
                ->first();

            if ($review) {
                $review->created_at = $review->created_at
                    ? date('d M Y, H:i', strtotime($review->created_at))
                    : null;
            }

            // Pertahankan field asli complaint dan tambahkan alias yang
            // dipakai Flutter serta data relasi yang dibutuhkan halaman detail.
            $data = array_merge((array) $complaint, [
                'judul' => $complaint->title,
                'titik_lokasi' => $complaint->address_note,
                'deskripsi' => $complaint->description,

                // Prioritas.
                'priority' => $priority,
                'priority_score' => $priority,
                'urgensi' => $priority->urgency_level ?? 'Tidak Diketahui',
                'urgency_level' => $priority->urgency_level ?? 'Tidak Diketahui',
                'saw_score' => $priority->saw_score ?? null,
                'final_score_wpm' => $priority->final_score_wpm ?? null,
                'adjusted_score' => $priority->adjusted_score ?? null,
                'dampak' => $dampak,
                'safety_impact' => $priority->safety_impact ?? null,
                'sensitivitas' => $sensitivitas,
                'time_sensitivity' => $priority->time_sensitivity ?? null,
                'alternatif' => $alternatif,
                'alternative_availability' => $priority->alternative_availability ?? null,
                'cakupan' => $cakupan,
                'population_coverage' => $priority->population_coverage ?? null,

                // Foto bukti warga.
                'attachments' => $attachments,
                'foto_bukti' => $attachments,

                // Riwayat tindakan Admin dan review warga.
                'riwayat_tindak_lanjut' => $riwayatTindakLanjut,
                'review' => $review,
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Detail pengaduan berhasil diambil.',
                'data' => $data,
            ], 200);
        } catch (\Throwable $e) {
            Log::error('ADMIN COMPLAINT SHOW ERROR', [
                'complaint_id' => $id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil detail pengaduan.',
            ], 500);
        }
    }

    // 3. POST: Menambahkan pengaduan.
    public function store(Request $request)
    {
        $validated = $request->validate([
            'tenant_id' => 'required|uuid',
            'user_id' => 'required|uuid',
            'category_id' => 'nullable|uuid',
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'address_note' => 'nullable|string',
            'status' => 'nullable|in:PENDING,DIPROSES,SELESAI',
            'is_anonymous' => 'nullable|boolean',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $id = (string) Str::uuid();
        $now = now();

        DB::table('complaints')->insert([
            'id' => $id,
            'tenant_id' => $validated['tenant_id'],
            'user_id' => $validated['user_id'],
            'category_id' => $validated['category_id'] ?? null,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'address_note' => $validated['address_note'] ?? null,
            'status' => $validated['status'] ?? 'PENDING',
            'is_anonymous' => $validated['is_anonymous'] ?? false,
            'location' => $this->makePointExpression(
                $validated['longitude'],
                $validated['latitude']
            ),
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $complaint = DB::table('complaints')
            ->where('id', $id)
            ->first();

        return response()->json([
            'status' => 'success',
            'message' => 'Pengaduan berhasil ditambahkan.',
            'data' => $complaint,
        ], 201);
    }

    // 4. PUT/PATCH: Mengubah pengaduan.
    public function update(Request $request, string $id)
    {
        $complaint = DB::table('complaints')
            ->where('id', $id)
            ->first();

        if (!$complaint) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengaduan tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'category_id' => 'sometimes|nullable|uuid',
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
            'address_note' => 'sometimes|nullable|string',
            'status' => 'sometimes|in:PENDING,DIPROSES,SELESAI',
            'is_anonymous' => 'sometimes|boolean',
            'latitude' => 'sometimes|required|numeric|between:-90,90',
            'longitude' => 'sometimes|required|numeric|between:-180,180',
        ]);

        if (empty($validated)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Tidak ada data yang dikirim untuk diperbarui.',
            ], 422);
        }

        $updates = $validated;

        // Jika koordinat berubah, geometri PostGIS juga diperbarui.
        if (
            array_key_exists('latitude', $validated) ||
            array_key_exists('longitude', $validated)
        ) {
            $latitude = $validated['latitude'] ?? $complaint->latitude;
            $longitude = $validated['longitude'] ?? $complaint->longitude;

            if ($latitude === null || $longitude === null) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Latitude dan longitude harus tersedia untuk memperbarui lokasi.',
                ], 422);
            }

            $updates['latitude'] = $latitude;
            $updates['longitude'] = $longitude;
            $updates['location'] = $this->makePointExpression(
                $longitude,
                $latitude
            );
        }

        $updates['updated_at'] = now();

        DB::table('complaints')
            ->where('id', $id)
            ->update($updates);

        $updatedComplaint = DB::table('complaints')
            ->where('id', $id)
            ->first();

        return response()->json([
            'status' => 'success',
            'message' => 'Pengaduan berhasil diperbarui.',
            'data' => $updatedComplaint,
        ], 200);
    }

    // 5. DELETE: Menghapus pengaduan.
    public function destroy(string $id)
    {
        $complaint = DB::table('complaints')
            ->where('id', $id)
            ->first();

        if (!$complaint) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengaduan tidak ditemukan.',
            ], 404);
        }

        DB::table('complaints')
            ->where('id', $id)
            ->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Pengaduan berhasil dihapus.',
        ], 200);
    }
}
