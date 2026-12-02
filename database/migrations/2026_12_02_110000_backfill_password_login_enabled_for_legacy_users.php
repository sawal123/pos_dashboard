<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'password_login_enabled')) {
            return;
        }

        $query = DB::table('users')
            ->whereNull('password_login_enabled')
            ->whereNotNull('password')
            ->where('password', '!=', '');

        if (Schema::hasTable('auth_identities')) {
            $query->whereNotExists(function ($sub): void {
                $sub->select(DB::raw('1'))
                    ->from('auth_identities')
                    ->whereColumn('auth_identities.user_id', 'users.id')
                    ->where('auth_identities.provider', 'google');
            });
        }

        $query->update(['password_login_enabled' => true]);
    }

    public function down(): void
    {
        // Intentional no-op: backfilled legacy manual accounts remain password-enabled.
    }
};
