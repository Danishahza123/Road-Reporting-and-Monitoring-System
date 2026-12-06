<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            // Used by the 50 m nearby/duplicate check (bounding-box prefilter).
            $table->index(['latitude', 'longitude'], 'reports_latitude_longitude_index');
            // Used by dashboard counts and open/closed filters.
            $table->index('status', 'reports_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropIndex('reports_latitude_longitude_index');
            $table->dropIndex('reports_status_index');
        });
    }
};
