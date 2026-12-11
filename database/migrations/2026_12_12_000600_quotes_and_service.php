<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B8: price list for quotes, GST place of supply, quote emails, AMC contracts and service tickets. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->nullable()->unique();
            $table->string('name', 300);
            $table->string('make', 80)->nullable();
            $table->string('section', 60)->default('General');
            $table->string('unit', 12)->default('Nos');
            $table->string('hsn', 8)->nullable();
            $table->decimal('gst_pct', 5, 2)->default(18);
            $table->unsignedBigInteger('rate');              // list selling rate, rupees
            $table->unsignedBigInteger('cost')->default(0);  // cost rate, rupees (quotes.margin only)
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('quote_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('quote_id')->constrained()->nullOnDelete();
            $table->string('hsn', 8)->nullable()->after('make');
        });

        Schema::table('quotes', function (Blueprint $table) {
            $table->string('place_of_supply', 40)->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->foreignId('emailed_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->string('link', 200)->nullable(); // in-app path for alerts that are not about a project
        });

        Schema::create('amc_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contract_no', 60)->nullable();
            $table->string('site', 200);
            $table->string('equipment', 500)->nullable();
            $table->string('kind', 20)->default('comprehensive');
            $table->date('start_on');
            $table->date('end_on');
            $table->unsignedBigInteger('value')->default(0);
            $table->unsignedTinyInteger('visits_per_year')->default(4);
            $table->string('status', 16)->default('active');
            $table->foreignId('renewed_from_id')->nullable()->constrained('amc_contracts')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('owner_id')->constrained('users');
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->timestamps();
            $table->index(['status', 'end_on']);
        });

        Schema::create('service_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('amc_contract_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16)->default('complaint'); // complaint | pm_visit
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('priority', 12)->default('normal');
            $table->string('status', 16)->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution')->nullable();
            $table->foreignId('owner_id')->constrained('users');
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->timestamps();
            $table->index(['status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_tickets');
        Schema::dropIfExists('amc_contracts');
        Schema::table('alerts', fn (Blueprint $t) => $t->dropColumn('link'));
        Schema::table('quotes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('emailed_contact_id');
            $t->dropColumn(['place_of_supply', 'emailed_at']);
        });
        Schema::table('quote_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('product_id');
            $t->dropColumn('hsn');
        });
        Schema::dropIfExists('products');
    }
};
