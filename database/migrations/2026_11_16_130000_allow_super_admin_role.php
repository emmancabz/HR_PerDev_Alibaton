<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException(
                'Super Admin role migration currently supports PostgreSQL only.'
            );
        }

        DB::statement(
            "ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check"
        );

        DB::statement(
            "ALTER TABLE users ADD CONSTRAINT users_role_check
             CHECK (role IN ('user', 'hr', 'admin', 'super_admin'))"
        );

        DB::statement(
            "CREATE UNIQUE INDEX users_single_super_admin_idx
             ON users (role)
             WHERE role = 'super_admin'"
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException(
                'Super Admin role migration currently supports PostgreSQL only.'
            );
        }

        $count = DB::table('users')
            ->where('role', 'super_admin')
            ->count();

        if ($count > 0) {
            throw new RuntimeException(
                'Cannot remove Super Admin role while accounts still use it.'
            );
        }

        DB::statement(
            "DROP INDEX IF EXISTS users_single_super_admin_idx"
        );

        DB::statement(
            "ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check"
        );

        DB::statement(
            "ALTER TABLE users ADD CONSTRAINT users_role_check
             CHECK (role IN ('user', 'hr', 'admin'))"
        );
    }
};
