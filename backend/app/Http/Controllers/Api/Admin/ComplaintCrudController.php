<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ComplaintCrudController extends Controller
{
    /**
     * Membuat ekspresi geometri PostGIS dari koordinat.
     *
     * ST_MakePoint menggunakan urutan:
     * longitude, latitude.
     */
    private function makePointExpression($longitude, $latitude)
    {
        $longitude = json_encode((float) $longitude);
        $latitude = json_encode((float) $latitude);

        return DB::raw(
            "ST_SetSRID(
                ST_MakePoint({$longitude}, {$latitude}),
                4326
            )"
        );
    }

    // 1. GET: Menampilkan seluruh pengaduan
    public function index()
    {
        $complaints = DB::table('complaints')
            ->orderByDesc('created_at')
            ->paginate(10);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar pengaduan berhasil diambil.',
            'data' => $complaints,
        ], 200);
    }

    // 2. GET BY ID: Menampilkan satu pengaduan
    public function show(string $id)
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

        return response()->json([
            'status' => 'success',
            'message' => 'Detail pengaduan berhasil diambil.',
            'data' => $complaint,
        ], 200);
    }

    // 3. POST: Menambahkan pengaduan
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

            // Koordinat wajib karena location di database NOT NULL.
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

            // Mengisi kolom PostGIS location.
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

    // 4. PUT/PATCH: Mengubah pengaduan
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

        // Jika koordinat berubah, geometri PostGIS juga harus diperbarui.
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

    // 5. DELETE: Menghapus pengaduan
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
