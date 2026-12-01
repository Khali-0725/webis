<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->foreignId('service_category_id')->nullable()->after('experience_years')->constrained('service_categories')->nullOnDelete();
        });

        Schema::table('provider_verification_documents', function (Blueprint $table) {
            $table->string('document_subtype', 30)->nullable()->after('document_type');
            $table->string('id_classification', 40)->nullable()->after('document_subtype');
            $table->index(['provider_profile_id', 'document_type', 'document_subtype']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE provider_verification_documents MODIFY document_type ENUM('government_id','selfie_with_id','barangay_clearance','nbi_clearance','skill_certificate','business_permit','other') NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::table('provider_verification_documents', function (Blueprint $table) {
            $table->dropIndex(['provider_profile_id', 'document_type', 'document_subtype']);
            $table->dropColumn(['document_subtype', 'id_classification']);
        });
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_category_id');
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE provider_verification_documents MODIFY document_type ENUM('government_id','barangay_clearance','nbi_clearance','skill_certificate','business_permit','other') NOT NULL");
        }
    }
};
