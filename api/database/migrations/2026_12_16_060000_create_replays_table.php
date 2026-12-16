<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('replays', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('captured_request_id')->constrained()->cascadeOnDelete();
            // Denormalised for the bin.{id} broadcast and the owner check.
            $table->foreignUuid('bin_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('target_url');
            // queued | sent | failed | blocked
            $table->string('status', 16)->default('queued');
            // The address actually connected to, after the SSRF guard resolved and pinned it.
            $table->string('resolved_ip', 45)->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_headers')->nullable();
            // First 64 KB, raw bytes (may be binary).
            $table->binary('response_body_excerpt')->nullable();
            $table->boolean('response_truncated')->default(false);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['captured_request_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('replays');
    }
};
