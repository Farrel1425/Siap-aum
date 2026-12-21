<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reklame_lt10_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jenis_izin_id')->unique()->constrained('jenis_izins');
            $table->json('assignments');
            $table->boolean('active')->default(false);
            $table->timestamps();
        });
        Schema::create('reklame_lt10_workflows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permohonan_id')->unique()->constrained('permohonans');
            $table->string('code')->default('REKLAME_PERMANEN_LT10');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('revision')->default(0);
            $table->string('stage')->default('fo')->index();
            $table->string('resume_stage')->nullable();
            $table->json('assignments');
            $table->json('applicant_data');
            $table->json('files');
            $table->json('technical')->nullable();
            $table->json('documents')->nullable();
            $table->json('history');
            $table->timestamp('visit_at')->nullable();
            $table->string('visit_location')->nullable();
            $table->string('rpr_decision')->nullable();
            $table->text('revision_note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reklame_lt10_workflows');
        Schema::dropIfExists('reklame_lt10_configs');
    }
};
