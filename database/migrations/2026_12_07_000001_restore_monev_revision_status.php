<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('tr_monev')
            ->where('status', 'draft')
            ->whereNotNull('submitted_at')
            ->update(['status' => 'revision_draft']);
    }

    public function down(): void
    {
        // Riwayat kiriman resmi tidak boleh dikembalikan menjadi draf biasa.
    }
};
