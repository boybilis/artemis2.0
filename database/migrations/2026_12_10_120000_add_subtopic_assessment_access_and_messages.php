<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('subtopics', function (Blueprint $table) {
            $table->boolean('assessment_requires_password')->default(false);
            $table->string('assessment_password_hash')->nullable();
            $table->text('assessment_pass_message')->nullable();
            $table->text('assessment_fail_message')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('subtopics', fn (Blueprint $table) => $table->dropColumn(['assessment_requires_password', 'assessment_password_hash', 'assessment_pass_message', 'assessment_fail_message']));
    }
};
