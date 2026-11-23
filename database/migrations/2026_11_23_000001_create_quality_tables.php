<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item Quality (port of CQARS): admin-editable rules, a stored score per item, and issues with a lifecycle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('field', 60);
            $table->string('type', 30);
            $table->jsonb('params')->nullable();
            $table->string('severity', 10);          // error | warning
            $table->string('category', 20);          // grouping on the dashboard: Content, Pricing, Media, ...
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('items', function (Blueprint $table) {
            // Stored so lists, filters and reports agree (fixes IP-2: completeness shown but never stored).
            $table->decimal('quality_score', 5, 2)->nullable()->index();
            $table->timestamp('quality_checked_at')->nullable();
        });

        Schema::create('quality_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quality_rule_id')->constrained()->cascadeOnDelete();
            $table->string('severity', 10);
            $table->string('message', 500);
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
        // At most one live issue per item and rule; closed ones are kept as history.
        DB::statement("CREATE UNIQUE INDEX quality_issues_one_live ON quality_issues (item_id, quality_rule_id) WHERE status <> 'closed'");

        Schema::create('quality_issue_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('comment', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_issue_events');
        Schema::dropIfExists('quality_issues');
        Schema::table('items', fn (Blueprint $table) => $table->dropColumn(['quality_score', 'quality_checked_at']));
        Schema::dropIfExists('quality_rules');
    }
};
