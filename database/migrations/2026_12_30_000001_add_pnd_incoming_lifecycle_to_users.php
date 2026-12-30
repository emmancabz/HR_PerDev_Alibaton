<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('incoming_status')->nullable()->index();
            $table->date('incoming_start_date')->nullable();
            $table->timestampTz('pnd_account_provisioned_at')->nullable();
            $table->timestampTz('pnd_account_activated_at')->nullable();
        });

        // Existing identities and credentials are retained; no passwords are rotated.
        DB::table('users')->where('employment_status', 'Incoming')->update([
            'incoming_status' => 'Active',
            'pnd_account_provisioned_at' => DB::raw('created_at'),
        ]);
        DB::table('users')->where('incoming_status', 'Active')
            ->where('pnd_access_status', 'Inactive')->update([
                'incoming_status' => 'Inactive',
                'employment_status' => 'Inactive',
            ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['incoming_status', 'incoming_start_date', 'pnd_account_provisioned_at', 'pnd_account_activated_at']);
        });
    }
};
