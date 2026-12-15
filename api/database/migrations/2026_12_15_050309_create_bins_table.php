<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bins', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Null user = anonymous bin.
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            // Public: part of the capture URL.
            $table->string('token', 32)->unique();
            // Anonymous bins only: sha256 of the viewer secret held by the browser.
            $table->string('viewer_secret_hash', 64)->nullable();
            $table->string('name')->nullable();
            $table->unsignedSmallInteger('response_status')->default(200);
            $table->json('response_headers');
            $table->text('response_body');
            $table->string('signature_scheme', 32)->nullable();
            $table->text('signature_secret_encrypted')->nullable();
            $table->unsignedInteger('request_count')->default(0);
            $table->timestamp('last_request_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bins');
    }
};
