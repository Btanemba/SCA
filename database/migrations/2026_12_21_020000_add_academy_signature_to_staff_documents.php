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
            $table->boolean('include_academy_signature')->default(false);
        });

        DB::table('staff_documents')
            ->where(function ($query) {
                $query->where('document_type', '!=', 'proposal')->orWhereNotNull('published_at');
            })
            ->update(['include_academy_signature' => true]);
    }

    public function down(): void
    {
        Schema::table('staff_documents', function (Blueprint $table) {
            $table->dropColumn('include_academy_signature');
        });
    }
};
