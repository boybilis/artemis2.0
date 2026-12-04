<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_assessment_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 100)->unique();
            $table->timestamps();
        });
        Schema::table('subtopics', function (Blueprint $table) {
            $table->foreignId('custom_assessment_type_id')->nullable()->constrained('custom_assessment_types')->restrictOnDelete();
            $table->unique(['topic_id', 'custom_assessment_type_id'], 'subtopics_topic_custom_type_unique');
        });
    }

    public function down(): void
    {
        Schema::table('subtopics', function (Blueprint $table) {
            $table->dropUnique('subtopics_topic_custom_type_unique');
            $table->dropConstrainedForeignId('custom_assessment_type_id');
        });
        Schema::dropIfExists('custom_assessment_types');
    }
};
