<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE public.personal_access_tokens
            ALTER COLUMN tokenable_id TYPE UUID
            USING tokenable_id::text::uuid
        ");
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Migration UUID tokenable_id tidak dapat dibatalkan secara otomatis.'
        );
    }
};