<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            // "After" photo and note an admin attaches when marking a report resolved.
            $table->string('resolution_photo_path')->nullable()->after('proof_photo_path');
            $table->text('resolution_note')->nullable()->after('resolution_photo_path');
            $table->timestamp('resolved_at')->nullable()->after('resolution_note');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropColumn(['resolution_photo_path', 'resolution_note', 'resolved_at']);
        });
    }
};
