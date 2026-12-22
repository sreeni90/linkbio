<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            // Lowercase, 3–30 characters. Unique across the installation.
            $table->string('handle', 30)->unique();
            $table->string('display_name', 80);
            $table->string('bio', 160)->nullable();
            $table->string('avatar_path')->nullable();
            $table->string('theme_key', 20)->default('paper');
            $table->json('colors_json')->nullable();
            // Points at the version visitors see. Null while draft or unpublished.
            $table->unsignedBigInteger('published_version_id')->nullable();
            $table->string('status', 20)->default('draft'); // draft, published, unpublished
            // Bumped on every draft edit, so the editor can tell unpublished changes apart.
            $table->unsignedInteger('draft_revision')->default(1);
            $table->unsignedInteger('published_revision')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            // Stable across edits and reorders, so printed or saved click links keep working.
            $table->string('stable_key', 16);
            $table->string('kind', 10)->default('link'); // link, social
            $table->string('label', 80);
            $table->string('destination', 2048);
            $table->unsignedSmallInteger('position');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['profile_id', 'stable_key']);
            $table->index(['profile_id', 'position']);
        });

        Schema::create('profile_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            // Immutable: the exact page visitors were shown, links included.
            $table->longText('snapshot_json');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
            $table->unique(['profile_id', 'version']);
        });

        Schema::create('daily_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->date('day_utc');
            $table->string('event_type', 10); // view, click
            // Views use the fixed key "_" so the unique index covers them too.
            $table->string('link_key', 16);
            $table->unsignedBigInteger('count')->default(0);
            $table->unique(['profile_id', 'day_utc', 'event_type', 'link_key'], 'daily_metrics_unique');
        });

        // Handles of deleted profiles stay reserved and are never handed out silently.
        Schema::create('retired_handles', function (Blueprint $table) {
            $table->id();
            $table->string('handle', 30)->unique();
            $table->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('retired_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retired_handles');
        Schema::dropIfExists('daily_metrics');
        Schema::dropIfExists('profile_versions');
        Schema::dropIfExists('links');
        Schema::dropIfExists('profiles');
    }
};
