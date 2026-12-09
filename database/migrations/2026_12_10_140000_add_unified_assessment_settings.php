<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('assessment_defaults', function (Blueprint $table) { $table->unsignedInteger('id')->primary(); $table->json('settings'); });
        foreach (['subtopics','topics','courses'] as $name) Schema::table($name, fn (Blueprint $table) => $table->json('assessment_settings')->nullable());
    }
    public function down(): void
    {
        foreach (['subtopics','topics','courses'] as $name) Schema::table($name, fn (Blueprint $table) => $table->dropColumn('assessment_settings'));
        Schema::dropIfExists('assessment_defaults');
    }
};
