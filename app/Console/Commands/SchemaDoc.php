<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Writes docs/DATABASE.md from the live database: every application table with
 * its columns, keys, checks and indexes, a Mermaid ERD of the foreign keys, and
 * the stored procedures and functions.
 *
 *   php artisan okaynauto:schema-doc
 *
 * Run it after any migration so the ERD and data-flow work stays in step.
 */
class SchemaDoc extends Command
{
    protected $signature = 'okaynauto:schema-doc';

    protected $description = 'Write docs/DATABASE.md from the live database';

    public function handle(): int
    {
        // Read as the owner of the tables: information_schema.triggers hides the triggers of tables the
        // website's login may only read, and since every write became a stored procedure that is all of them.
        DB::setDefaultConnection('pgsql_owner');

        // Laravel's own tables: not part of the store's data model.
        $framework = ['cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'sessions', 'password_reset_tokens'];

        // Module => [table => what one row is].
        $modules = [
            'Administration (phases 0 and 5)' => [
                'users' => 'A staff account (owner, cashier, inventory) and its sign-in state.',
                'sign_in_attempts' => 'One sign-in try, successful or not (the sign-in history and the lock after 5 wrong tries).',
                'role_permissions' => 'The level (allowed, owner approval, no access) one role has for one permission.',
                'settings' => 'One Settings section (store, sales, pricing, billing, inventory, security) as JSON values.',
                'audit_logs' => 'One audited action: who, when, what, before/after, reason. Cannot be changed or deleted (trigger).',
                'document_sequences' => 'The last number used for one document prefix (SR, PO, OR, ...), so numbers never repeat.',
                'backups' => 'One backup file (pg_dump), including failed attempts.',
                'backup_restores' => 'One restore: which backup or uploaded file, the safety copy made first, who and why.',
                'backup_schedule' => 'The daily automatic backup settings (always one row).',
            ],
            'Inventory (phase 1)' => [
                'categories' => 'A product category.',
                'products' => 'A product sold in the store, with its current stock, cost and selling price.',
                'product_conversions' => 'A pack unit of a product, e.g. 1 box = 12 bottles.',
                'product_prices' => 'One price change of a product (price history).',
                'stock_movements' => 'One change to a product\'s stock (sale, delivery, return, adjustment, count). Read-only (trigger).',
                'stock_counts' => 'A physical count session.',
                'stock_count_lines' => 'One product counted in a physical count, with its variance.',
                'stock_alerts' => 'A product that dropped to its own low-stock level (products.low_stock_level); resolved when restocked.',
            ],
            'Suppliers (phases 1 and 2)' => [
                'suppliers' => 'A supplier and its payment terms (30 to 120 days).',
                'supplier_agents' => 'A sales agent of a supplier.',
                'supplier_products' => 'A product a supplier sells: listed with no cost (from the product form), with a quote, or taken off its list. Delivered costs come from delivery_lines.',
                'supplier_invoices' => 'A supplier invoice (one per delivery) in Accounts Payable.',
                'supplier_payments' => 'A check paid against a supplier invoice (voided, never deleted).',
            ],
            'Purchasing (phase 2)' => [
                'purchase_orders' => 'An order sent to a supplier.',
                'purchase_order_lines' => 'One product ordered on a purchase order.',
                'deliveries' => 'One delivery received against a purchase order.',
                'delivery_lines' => 'One product in a delivery: accepted, rejected (with a reason) and its cost.',
                'supplier_returns' => 'Items sent back to a supplier from a delivery, for replacement or credit.',
                'supplier_return_lines' => 'One product in a supplier return.',
            ],
            'Sales (phase 3)' => [
                'sales' => 'One receipt (cash or credit), with its discount and cancellation state.',
                'sale_items' => 'One product on a receipt, with its unit price and unit cost at the time of sale.',
                'sale_releases' => 'Pending items handed over later, when stock arrived.',
                'sale_returns' => 'A return or exchange against a receipt.',
                'sale_return_items' => 'One product returned, and whether it went back into stock.',
            ],
            'Customers & Billing (phases 3 and 4)' => [
                'customers' => 'A trusted customer allowed to buy on credit (walk-ins are not stored).',
                'customer_payments' => 'A payment received (official receipt, OR); applied to the oldest receipts first.',
                'customer_payment_corrections' => 'One correction of a payment: what it said before and after.',
                'customer_refunds' => 'Part of a customer\'s advance paid back to them.',
                'statement_corrections' => 'The owner\'s correction to an issued month-end Statement of Account.',
            ],
        ];

        $described = array_merge(...array_values($modules));
        $tables = array_column(DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY 1"), 'tablename');
        $tables = array_values(array_diff($tables, $framework));
        if ($missing = array_diff($tables, array_keys($described))) {
            $this->error('Add these tables to a module in '.self::class.': '.implode(', ', $missing));

            return self::FAILURE;
        }

        $columns = collect(DB::select(<<<'SQL'
            SELECT c.table_name, c.column_name, c.is_nullable = 'YES' AS nullable, c.column_default,
                   format_type(a.atttypid, a.atttypmod) AS type, c.ordinal_position
            FROM information_schema.columns c
            JOIN pg_attribute a ON a.attrelid = ('public.' || quote_ident(c.table_name))::regclass AND a.attname = c.column_name
            WHERE c.table_schema = 'public'
            ORDER BY c.table_name, c.ordinal_position
            SQL))->groupBy('table_name');

        $constraints = collect(DB::select(<<<'SQL'
            SELECT rel.relname AS table_name, con.conname AS name, con.contype AS kind,
                   pg_get_constraintdef(con.oid) AS definition,
                   ARRAY(SELECT att.attname FROM unnest(con.conkey) k JOIN pg_attribute att ON att.attrelid = con.conrelid AND att.attnum = k)::text[] AS cols,
                   frel.relname AS ref_table
            FROM pg_constraint con
            JOIN pg_class rel ON rel.oid = con.conrelid
            JOIN pg_namespace n ON n.oid = rel.relnamespace AND n.nspname = 'public'
            LEFT JOIN pg_class frel ON frel.oid = con.confrelid
            ORDER BY rel.relname, con.contype, con.conname
            SQL))->map(function ($c) {
            $c->cols = $c->cols === '{}' ? [] : explode(',', trim($c->cols, '{}'));

            return $c;
        })->groupBy('table_name');

        $indexes = collect(DB::select(<<<'SQL'
            SELECT i.tablename AS table_name, i.indexname AS name, i.indexdef AS definition
            FROM pg_indexes i
            WHERE i.schemaname = 'public'
              AND NOT EXISTS (SELECT 1 FROM pg_constraint c WHERE c.conname = i.indexname)
            ORDER BY i.tablename, i.indexname
            SQL))->groupBy('table_name');

        $triggers = collect(DB::select(<<<'SQL'
            SELECT event_object_table AS table_name, trigger_name AS name,
                   action_timing || ' ' || string_agg(event_manipulation, ' OR ' ORDER BY array_position(ARRAY['INSERT', 'UPDATE', 'DELETE']::text[], event_manipulation::text)) AS timing
            FROM information_schema.triggers WHERE trigger_schema = 'public'
            GROUP BY event_object_table, trigger_name, action_timing
            SQL))->groupBy('table_name');

        $short = fn (string $type) => strtr($type, [
            'character varying' => 'varchar', 'timestamp(0) without time zone' => 'timestamp', 'timestamp without time zone' => 'timestamp',
            'time(0) without time zone' => 'time', 'time without time zone' => 'time', 'character' => 'char', 'double precision' => 'double',
        ]);

        // Mermaid ERD: every table with its keys, and every foreign key as a relationship.
        $erd = ['erDiagram'];
        foreach ($tables as $table) {
            $cons = $constraints->get($table, collect());
            $pk = $cons->where('kind', 'p')->pluck('cols')->flatten()->all();
            $fk = $cons->where('kind', 'f')->pluck('cols')->flatten()->all();
            $erd[] = "    $table {";
            foreach ($columns[$table] as $col) {
                if (in_array($col->column_name, $pk) || in_array($col->column_name, $fk)) {
                    $keys = implode(',', array_filter([in_array($col->column_name, $pk) ? 'PK' : null, in_array($col->column_name, $fk) ? 'FK' : null]));
                    $erd[] = '        '.preg_replace('/[^a-z0-9_]/', '_', $short($col->type)).' '.$col->column_name.' '.$keys;
                }
            }
            $erd[] = '    }';
        }
        foreach ($tables as $table) {
            foreach ($constraints->get($table, collect())->where('kind', 'f') as $fk) {
                if (! in_array($fk->ref_table, $tables)) {
                    continue;
                }
                $nullable = $columns[$table]->whereIn('column_name', $fk->cols)->contains('nullable', true);
                $unique = $constraints->get($table, collect())->whereIn('kind', ['u', 'p'])->contains(fn ($u) => $u->cols == $fk->cols);
                $left = $nullable ? '|o' : '||';
                $right = $unique ? 'o|' : 'o{';
                $erd[] = "    {$fk->ref_table} $left--$right $table : \"".implode(', ', $fk->cols).'"';
            }
        }

        $md = [];
        $md[] = '# OkayNAuto database';
        $md[] = '';
        $md[] = 'Generated from the live PostgreSQL database by `php artisan okaynauto:schema-doc` on '.now()->format('M d, Y').'. Do not edit by hand: change the migration, run `php artisan migrate:fresh --seed`, then run the command again.';
        $md[] = '';
        $md[] = count($tables).' application tables. Laravel\'s own tables ('.implode(', ', $framework).') are left out: they are framework plumbing, not store data. Sessions and cache are kept in files, not in these tables.';
        $md[] = '';
        $md[] = '## Conventions';
        $md[] = '';
        $md[] = '- Every table has an `id` primary key unless noted; foreign keys end in `_id` or name the role (`received_by`, `created_by` → `users`).';
        $md[] = '- Money is `numeric(12,2)`, in pesos. Times are `timestamp` in Asia/Manila time.';
        $md[] = '- Statuses are short text checked by a CHECK constraint (the allowed values are listed under each table) and mirrored by a PHP enum in `app/Enums`.';
        $md[] = '- Business records are never deleted: sales are cancelled, payments are voided, suppliers are deactivated. Every change writes `audit_logs`.';
        $md[] = '- Stock changes only by adding a `stock_movements` row; `products.stock` is the running total.';
        $md[] = '- Document numbers (SR-0168, OR-0053, PO-0062, ...) are the row `id` with a prefix; `document_sequences` hands them out.';
        $md[] = '';
        $md[] = '## Modules';
        $md[] = '';
        $md[] = '| Module | Tables |';
        $md[] = '|---|---|';
        foreach ($modules as $module => $list) {
            $md[] = "| $module | ".implode(', ', array_map(fn ($t) => "[`$t`](#$t)", array_keys($list))).' |';
        }
        $md[] = '';
        $md[] = '## Entity-relationship diagram';
        $md[] = '';
        $md[] = 'Keys only; the columns are listed per table below. `||--o{` is one-to-many with a required foreign key, `|o--o{` one-to-many with an optional one.';
        $md[] = '';
        $md[] = '```mermaid';
        array_push($md, ...$erd);
        $md[] = '```';
        $md[] = '';

        foreach ($modules as $module => $list) {
            $md[] = "## $module";
            $md[] = '';
            foreach ($list as $table => $what) {
                $cons = $constraints->get($table, collect());
                $pk = $cons->where('kind', 'p')->pluck('cols')->flatten()->all();
                $fks = $cons->where('kind', 'f');
                $uniques = $cons->where('kind', 'u');
                $md[] = "### $table";
                $md[] = '';
                $md[] = $what;
                $md[] = '';
                $md[] = '| Column | Type | Null | Default | Key |';
                $md[] = '|---|---|---|---|---|';
                foreach ($columns[$table] as $col) {
                    $key = [];
                    if (in_array($col->column_name, $pk)) {
                        $key[] = 'PK';
                    }
                    foreach ($fks as $fk) {
                        if (in_array($col->column_name, $fk->cols)) {
                            $key[] = "FK → `{$fk->ref_table}`";
                        }
                    }
                    foreach ($uniques as $u) {
                        if (in_array($col->column_name, $u->cols)) {
                            $key[] = count($u->cols) > 1 ? 'UQ ('.implode(', ', $u->cols).')' : 'UQ';
                        }
                    }
                    $default = $col->column_default;
                    $default = $default === null ? '' : (str_starts_with($default, 'nextval(') ? 'auto' : '`'.preg_replace('/::[a-z ]+$/', '', $default).'`');
                    $md[] = "| `{$col->column_name}` | ".$short($col->type).' | '.($col->nullable ? 'yes' : '').' | '.$default.' | '.implode(', ', array_unique($key)).' |';
                }
                $checks = $cons->where('kind', 'c');
                if ($checks->isNotEmpty()) {
                    $md[] = '';
                    $md[] = 'Checks:';
                    foreach ($checks as $check) {
                        $md[] = '- `'.preg_replace('/\s+/', ' ', $check->definition).'`';
                    }
                }
                if ($indexes->has($table)) {
                    $md[] = '';
                    $md[] = 'Indexes:';
                    foreach ($indexes[$table] as $index) {
                        $md[] = '- `'.preg_replace('/ ON public\.\w+ USING btree/', '', preg_replace('/^CREATE (UNIQUE )?INDEX /', 'CREATE $1INDEX ', $index->definition)).'`';
                    }
                }
                if ($triggers->has($table)) {
                    $md[] = '';
                    $md[] = 'Triggers:';
                    foreach ($triggers[$table] as $trigger) {
                        $md[] = "- `{$trigger->name}` ({$trigger->timing})";
                    }
                }
                $md[] = '';
            }
        }

        // Stored procedures and functions (the website writes only through the procedures).
        // Extensions' routines are left out; "Run by" is who was granted EXECUTE.
        $routines = collect(DB::select(<<<'SQL'
            SELECT p.proname AS name, p.prokind AS kind, pg_get_function_identity_arguments(p.oid) AS args,
                   pg_get_function_result(p.oid) AS result, p.prosecdef AS definer,
                   (SELECT string_agg(DISTINCT r.rolname, ', ' ORDER BY r.rolname)
                      FROM aclexplode(p.proacl) a JOIN pg_roles r ON r.oid = a.grantee
                     WHERE a.privilege_type = 'EXECUTE' AND r.rolname LIKE 'okn\_%') AS run_by
            FROM pg_proc p
            JOIN pg_namespace n ON n.oid = p.pronamespace
            LEFT JOIN pg_depend d ON d.objid = p.oid AND d.deptype = 'e'
            WHERE n.nspname = 'public' AND d.objid IS NULL AND p.prokind IN ('p', 'f')
            ORDER BY p.prokind DESC, p.proname, args
            SQL));
        $argNames = fn (string $args) => $args === '' ? '' : implode(', ', array_map(
            fn ($arg) => preg_replace('/^(?:IN\s+)?((?:OUT|INOUT)\s+)?(\w+)\s.*$/', '$1$2', trim($arg)), explode(',', $args)));

        $procedures = $routines->where('kind', 'p');
        $functions = $routines->where('kind', 'f');
        $md[] = '## Stored procedures and functions';
        $md[] = '';
        $md[] = $procedures->count().' procedures and '.$functions->count().' functions. Every insert, update and delete the website makes goes through a procedure (`App\Support\Procedure::call()`); its login may only read the tables. "Definer" routines run with the table owner\'s rights; "Run by" lists the roles granted EXECUTE (none: called only by other routines or triggers).';
        $md[] = '';
        foreach (['Procedures (all data changes)' => $procedures, 'Functions (reads, checks and triggers)' => $functions] as $title => $list) {
            $md[] = "### $title";
            $md[] = '';
            $md[] = '| Name | Arguments | Returns | Definer | Run by |';
            $md[] = '|---|---|---|---|---|';
            foreach ($list as $r) {
                $md[] = "| `{$r->name}` | ".($argNames($r->args) ?: '—').' | '.($r->kind === 'p' ? '—' : '`'.$r->result.'`').' | '.($r->definer ? 'yes' : '').' | '.($r->run_by ?: '—').' |';
            }
            $md[] = '';
        }

        file_put_contents(base_path('docs/DATABASE.md'), implode("\n", $md));
        $this->info('Wrote docs/DATABASE.md: '.count($tables).' tables, '.$procedures->count().' procedures, '.$functions->count().' functions.');

        return self::SUCCESS;
    }
}
