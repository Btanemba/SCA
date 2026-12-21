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
            $table->foreignId('person_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('staff_documents')->whereNull('person_id')->exists()) {
            throw new RuntimeException('Cannot require document recipients while recipient-free documents exist.');
        }

        Schema::table('staff_documents', function (Blueprint $table) {
            $table->foreignId('person_id')->nullable(false)->change();
        });
    }
};
