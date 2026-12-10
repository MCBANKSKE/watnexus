<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Older accounts could end up with no company admin (e.g. owners attached as
 * "member"), which hides the Team page. Account owners become admins, and a
 * company still without an admin gets its earliest member promoted.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('company_user')
            ->whereIn('user_id', DB::table('users')->where('is_superadmin', true)->select('id'))
            ->where('role', '!=', 'admin')
            ->update(['role' => 'admin']);

        $withAdmin = DB::table('company_user')->where('role', 'admin')->where('is_active', true)->pluck('company_id')->unique();

        DB::table('company_user')->where('is_active', true)->whereNotIn('company_id', $withAdmin)
            ->orderBy('created_at')->orderBy('id')->get()->unique('company_id')
            ->each(fn ($row) => DB::table('company_user')->where('id', $row->id)->update(['role' => 'admin']));
    }

    public function down(): void
    {
        // Nothing to undo safely.
    }
};
