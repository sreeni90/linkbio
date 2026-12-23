<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Agency branding: an agency running pages for its clients shows its own
        // name, logo and colour in the app, and an optional credit on the pages.
        Schema::create('workspace_brandings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('agency_name', 60);
            $table->string('website', 2048)->nullable();
            // A re-encoded PNG under the workspace folder, so backups include it.
            $table->string('logo_path')->nullable();
            $table->char('accent_color', 7)->nullable();
            $table->timestamps();
        });

        Schema::table('profiles', function (Blueprint $table) {
            // Part of the draft and the published snapshot: whether the page shows the agency credit.
            $table->boolean('show_agency_credit')->default(true)->after('colors_json');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('show_agency_credit');
        });
        Schema::dropIfExists('workspace_brandings');
    }
};
