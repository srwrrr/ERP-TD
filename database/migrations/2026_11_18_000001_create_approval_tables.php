<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IMPROVEMENT I-3 (fixes W6 / W6b): one approval engine instead of ad-hoc status flips.
 *  - approval_policies: per action, an amount threshold and which permission may decide at each tier
 *  - approval_requests: one row per thing awaiting / having received a decision, with who decided and why
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_policies', function (Blueprint $t) {
            $t->id();
            $t->string('action', 60)->unique();            // e.g. sale.return
            $t->string('label');
            $t->decimal('threshold', 14, 2)->nullable();    // amounts above this need the high tier; null = single tier
            $t->string('standard_permission');              // may approve up to the threshold
            $t->string('high_permission')->nullable();      // may approve any amount
            $t->timestamps();
        });

        Schema::create('approval_requests', function (Blueprint $t) {
            $t->id();
            $t->string('action', 60);
            $t->string('subject_type', 60);
            $t->unsignedBigInteger('subject_id');
            $t->decimal('amount', 14, 2)->default(0);
            $t->string('tier', 10)->default('standard');    // standard | high (fixed when requested)
            $t->string('status', 12)->default('pending');   // pending | approved | rejected
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('comment', 255)->nullable();
            $t->timestamps();
            $t->index(['subject_type', 'subject_id']);
            $t->index(['action', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_policies');
    }
};
