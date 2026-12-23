<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            // One custom domain per profile. It shows that profile's published page at its root.
            $table->foreignId('profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('hostname', 191);
            $table->char('verification_token', 32);
            // Set only while verified. Its unique index lets one profile at a time serve a host,
            // however many workspaces have claimed it and are still waiting.
            $table->string('verified_hostname', 191)->nullable()->unique();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->unsignedTinyInteger('failed_checks')->default(0);
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->foreignId('suspended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'hostname']);
            $table->index('hostname');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_domains');
    }
};
