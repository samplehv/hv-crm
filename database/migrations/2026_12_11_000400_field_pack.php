<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Site-visit photos are documents linked to the visit.
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('activity_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
        });
        // DPDP (J12): consent to receive WhatsApp messages, recorded before templates are offered.
        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('whatsapp_consent_at')->nullable()->after('collected_on');
            $table->foreignId('whatsapp_consent_by')->nullable()->after('whatsapp_consent_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_consent_by');
            $table->dropColumn('whatsapp_consent_at');
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('activity_id');
        });
    }
};
