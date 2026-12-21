<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_documents', function (Blueprint $table) {
            $table->string('body_format', 10)->default('plain');
            $table->string('pdf_path')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('staff_documents')
            ->whereNotNull('pdf_path')->orWhere('body_format', 'html')->exists()) {
            throw new RuntimeException('Cannot remove document formats while formatted or uploaded documents exist.');
        }

        Schema::table('staff_documents', function (Blueprint $table) {
            $table->dropColumn(['body_format', 'pdf_path']);
        });
    }
};
