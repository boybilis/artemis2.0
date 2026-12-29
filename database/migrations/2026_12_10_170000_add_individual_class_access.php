<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('course_batches', function (Blueprint $table) {
            $table->string('class_type', 20)->default('batch');
            $table->unsignedInteger('access_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('course_batches', fn (Blueprint $table) => $table->dropColumn(['class_type', 'access_days']));
    }
};
