<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IMPROVEMENT I-1 (fixes weakness W1): data scope belongs to a role's grant of a permission, not to the
 * permission itself. The baseline kept a `permissions.data_scope` column that was always 'all'.
 * Scopes: own (records the user created) < branch (records in the user's branches) < all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('role_permissions', function (Blueprint $t) {
            $t->string('data_scope', 10)->default('branch');
        });

        // Keep today's behaviour: the administrator role sees everything, others stay branch-limited.
        $admin = DB::table('roles')->where('slug', 'admin')->value('id');
        if ($admin) {
            DB::table('role_permissions')->where('role_id', $admin)->update(['data_scope' => 'all']);
        }

        Schema::table('permissions', function (Blueprint $t) {
            $t->dropColumn('data_scope');
        });
    }

    public function down(): void
    {
        Schema::table('permissions', function (Blueprint $t) {
            $t->string('data_scope', 20)->default('all');
        });
        Schema::table('role_permissions', function (Blueprint $t) {
            $t->dropColumn('data_scope');
        });
    }
};
