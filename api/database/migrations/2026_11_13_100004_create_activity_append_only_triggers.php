<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Append-only activity tables (P1-05, P1 = A). The database refuses UPDATE, DELETE and TRUNCATE on
| every activity table, whoever asks, the local superuser included (inventory I2 probe). The one
| bypass, SET session_replication_role = replica, needs superuser rights; it closes with the
| application's own database role (TD-019, C4). Structure only: no row is written.
*/
return new class extends Migration
{
    private const TABLES = ['company_activity', 'account_activity', 'platform_activity'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prodmee_refuse_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'append-only: % on % is refused', TG_OP, TG_TABLE_NAME
                    USING ERRCODE = 'insufficient_privilege';
            END
            $$;
            SQL);

        foreach (self::TABLES as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_no_update_delete BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION prodmee_refuse_change()");
            DB::unprepared("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION prodmee_refuse_change()");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update_delete ON {$table}");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_truncate ON {$table}");
        }
        DB::unprepared('DROP FUNCTION IF EXISTS prodmee_refuse_change()');
    }
};
