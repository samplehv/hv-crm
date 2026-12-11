<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * HV CRM business tables. Money is stored as integer rupees (no float).
 * Every branch-scoped table carries branch_id and owner_id; access is
 * enforced by App\Support\Visibility + policies (see CLAUDE.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role', 20);
            $table->string('permission', 60);
            $table->boolean('allowed')->default(false);
            $table->timestamps();
            $table->unique(['role', 'permission']);
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('type', 20)->default('client'); // client | consultant | competitor
            $table->string('sector', 30)->nullable();     // Government, PSU, Defence, Private, Healthcare...
            $table->string('city', 80)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('address', 300)->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['branch_id', 'type']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('name', 120);
            $table->string('designation', 120)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 190)->nullable();
            // DPDP: where the data came from, why we hold it, consent state.
            $table->string('source', 40)->nullable();
            $table->string('purpose', 160)->default('Sales follow-up for HVAC projects');
            $table->date('collected_on')->nullable();
            $table->timestamp('consent_withdrawn_at')->nullable();
            $table->timestamp('erased_at')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['branch_id', 'owner_id']);
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('pipeline', 10)->default('tender'); // tender | direct
            $table->string('stage', 30)->default('enquiry');
            $table->string('forecast_override', 20)->nullable();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('consultant_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 40)->nullable();
            $table->string('requirement_type', 40)->nullable();
            $table->unsignedBigInteger('value')->nullable();       // rupees
            $table->date('expected_close')->nullable();
            // Tender details
            $table->string('tender_portal', 40)->nullable();
            $table->string('tender_ref', 80)->nullable();
            $table->boolean('go_decision')->nullable();
            $table->date('prebid_date')->nullable();
            $table->date('bid_due')->nullable();
            $table->date('survey_date')->nullable();
            $table->foreignId('survey_engineer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('boq_attached')->default(false);
            $table->date('bid_submitted_on')->nullable();
            $table->string('technical_result', 20)->nullable();
            $table->text('clarifications')->nullable();
            $table->string('l1_position', 5)->nullable();
            $table->unsignedBigInteger('final_value')->nullable();
            $table->string('loa_number', 80)->nullable();
            $table->date('loa_date')->nullable();
            $table->string('po_number', 80)->nullable();
            $table->boolean('handover_done')->default(false);
            $table->string('lost_reason', 30)->nullable();
            $table->foreignId('winning_competitor_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->unsignedBigInteger('l1_rate')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'owner_id']);
            $table->index(['stage', 'bid_due']);
        });

        // Extra access granted on one project (admin to anyone, manager to own-branch engineers).
        Schema::create('project_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('can_edit')->default(false);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'user_id']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // call, whatsapp, meeting, site_visit, note, email, stage, approval, system
            $table->string('outcome', 40)->nullable();
            $table->text('body')->nullable();
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();
            $table->timestamps();
            $table->index(['project_id', 'created_at']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->date('due_on')->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->index(['assignee_id', 'done_at', 'due_on']);
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('revision')->default(0); // R0, R1...
            $table->string('status', 20)->default('draft'); // draft, pending, approved, rejected, sent
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->unsignedTinyInteger('valid_days')->default(30);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'revision']);
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->string('section', 60)->default('General');
            $table->string('description', 300);
            $table->string('make', 80)->nullable();
            $table->string('unit', 12)->default('Nos');
            $table->decimal('qty', 12, 2)->default(1);
            $table->unsignedBigInteger('rate');      // selling rate, rupees
            $table->unsignedBigInteger('cost')->default(0); // cost rate, rupees (margin; restricted)
            $table->decimal('gst_pct', 5, 2)->default(18);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('guarantees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 3); // EMD | PBG
            $table->unsignedBigInteger('amount');
            $table->string('mode', 20)->nullable(); // DD, BG, Online, FDR
            $table->string('bank', 80)->nullable();
            $table->string('number', 60)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable(); // refund due (EMD) or expiry (PBG)
            $table->string('status', 20)->default('active'); // active, refunded, released, forfeited
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        // Append-only history used by the "This week" review.
        Schema::create('project_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('field', 40);
            $table->string('old_value', 200)->nullable();
            $table->string('new_value', 200)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['created_at']);
        });

        // Tamper-evident audit log (hash chain). No updates or deletes, ever.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->json('meta')->nullable();
            $table->string('prev_hash', 64)->nullable();
            $table->string('hash', 64);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['action', 'created_at']);
        });

        // Email sign-in codes and trusted devices for admin/director.
        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash', 255);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trusted_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('label', 120)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('data_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20); // access, correction, erasure, withdrawal
            $table->string('status', 20)->default('open');
            $table->date('due_on');
            $table->string('note', 500)->nullable();
            $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        $this->protectAuditLog();
    }

    /** Database-level guard: the audit log can only be appended to. */
    private function protectAuditLog(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $db = Schema::getConnection();
        if ($driver === 'sqlite') {
            $db->statement("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs BEGIN SELECT RAISE(ABORT, 'audit log is append-only'); END;");
            $db->statement("CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs BEGIN SELECT RAISE(ABORT, 'audit log is append-only'); END;");
        } elseif ($driver === 'pgsql') {
            $db->statement("CREATE OR REPLACE FUNCTION audit_logs_block() RETURNS trigger LANGUAGE plpgsql SET search_path = '' AS \$\$ BEGIN RAISE EXCEPTION 'audit log is append-only'; END; \$\$;");
            $db->statement('CREATE TRIGGER audit_logs_no_change BEFORE UPDATE OR DELETE ON audit_logs FOR EACH ROW EXECUTE FUNCTION audit_logs_block();');
        }
    }

    public function down(): void
    {
        foreach (['data_requests', 'trusted_devices', 'login_codes', 'audit_logs', 'project_changes', 'guarantees', 'quote_items', 'quotes', 'tasks', 'activities', 'project_shares', 'projects', 'contacts', 'clients', 'role_permissions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
