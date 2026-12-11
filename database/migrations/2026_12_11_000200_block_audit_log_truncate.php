<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** F-3: also block TRUNCATE on the audit log (Postgres). SQLite has no TRUNCATE. */
return new class extends Migration
{
    public function up(): void
    {
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'pgsql') {
            $db->statement('CREATE TRIGGER audit_logs_no_truncate BEFORE TRUNCATE ON audit_logs FOR EACH STATEMENT EXECUTE FUNCTION audit_logs_block();');
        }
    }

    public function down(): void
    {
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'pgsql') {
            $db->statement('DROP TRIGGER IF EXISTS audit_logs_no_truncate ON audit_logs;');
        }
    }
};
