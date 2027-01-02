<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Retire only the experimental setup codes, not actual credentials.
        DB::table('users')->whereNotNull('pnd_setup_code_digest')
            ->orWhereNotNull('pnd_setup_code_expires_at')->update([
                'pnd_setup_code_digest' => null,
                'pnd_setup_code_expires_at' => null,
            ]);
    }

    public function down(): void
    {
        // Revoked setup codes must not be resurrected.
    }
};
