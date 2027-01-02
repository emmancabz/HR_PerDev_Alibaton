<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pnd_setup_code_digest', 64)->nullable()->unique();
            $table->timestampTz('pnd_setup_code_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['pnd_setup_code_digest']);
            $table->dropColumn(['pnd_setup_code_digest', 'pnd_setup_code_expires_at']);
        });
    }
};
