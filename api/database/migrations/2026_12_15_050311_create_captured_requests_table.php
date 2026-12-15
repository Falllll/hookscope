<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('captured_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('bin_id')->constrained()->cascadeOnDelete();
            // Per-bin running number, shown in the viewer as #0001, #0002, ...
            $table->unsignedInteger('sequence');
            $table->string('method', 16);
            // Path suffix after /h/{token}, always starting with "/".
            $table->text('path');
            $table->json('query');
            $table->json('headers');
            $table->string('content_type')->nullable();
            // Raw bytes exactly as received (signatures are computed over them).
            $table->binary('body')->nullable();
            $table->unsignedInteger('body_size');
            $table->string('ip', 45)->nullable();
            $table->timestamp('received_at', 6);

            $table->index(['bin_id', 'received_at']);
            $table->unique(['bin_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('captured_requests');
    }
};
