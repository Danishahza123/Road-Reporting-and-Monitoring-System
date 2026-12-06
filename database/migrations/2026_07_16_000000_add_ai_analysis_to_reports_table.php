<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->string('ai_defect_class', 40)->nullable()->after('proof_photo_path');
            $table->string('ai_defect_type', 120)->nullable()->after('ai_defect_class');
            $table->decimal('ai_confidence', 5, 4)->nullable()->after('ai_defect_type');
            $table->json('ai_detections')->nullable()->after('ai_confidence');
            $table->text('ai_description')->nullable()->after('ai_detections');
            $table->text('maintenance_recommendation')->nullable()->after('ai_description');
            $table->string('ai_analysis_model')->nullable()->after('maintenance_recommendation');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropColumn([
                'ai_defect_class',
                'ai_defect_type',
                'ai_confidence',
                'ai_detections',
                'ai_description',
                'maintenance_recommendation',
                'ai_analysis_model',
            ]);
        });
    }
};

