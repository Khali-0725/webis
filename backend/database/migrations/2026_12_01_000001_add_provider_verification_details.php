<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/** Migration to add provider verification details. Tables referenced: provider_profiles, provider_verification_documents. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('provider_profiles', 'service_category_id')) {
            Schema::table('provider_profiles', function (Blueprint $table) {
                $table->foreignId('service_category_id')->nullable()->after('experience_years')->constrained('service_categories')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('provider_verification_documents', 'document_subtype')) {
            Schema::table('provider_verification_documents', function (Blueprint $table) {
                $table->string('document_subtype', 30)->nullable()->after('document_type');
            });
        }
        if (! Schema::hasColumn('provider_verification_documents', 'id_classification')) {
            Schema::table('provider_verification_documents', function (Blueprint $table) {
                $table->string('id_classification', 40)->nullable()->after('document_subtype');
            });
        }
        $indexes = collect(Schema::getIndexes('provider_verification_documents'))->pluck('name');
        if (! $indexes->contains('provider_verification_documents_type_subtype_idx')) {
            Schema::table('provider_verification_documents', function (Blueprint $table) {
                $table->index(['provider_profile_id', 'document_type', 'document_subtype'], 'provider_verification_documents_type_subtype_idx');
            });
        }
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE provider_verification_documents MODIFY document_type ENUM('government_id','selfie_with_id','barangay_clearance','nbi_clearance','skill_certificate','business_permit','other') NOT NULL");
        }
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('provider_verification_documents', function (Blueprint $table) {
            if (Schema::hasColumn('provider_verification_documents', 'document_subtype')) {
                $table->dropColumn('document_subtype');
            }
            if (Schema::hasColumn('provider_verification_documents', 'id_classification')) {
                $table->dropColumn('id_classification');
            }
        });
        if (Schema::hasColumn('provider_profiles', 'service_category_id')) {
            Schema::table('provider_profiles', function (Blueprint $table) {
                $table->dropConstrainedForeignId('service_category_id');
            });
        }
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE provider_verification_documents MODIFY document_type ENUM('government_id','barangay_clearance','nbi_clearance','skill_certificate','business_permit','other') NOT NULL");
        }
    }
};
