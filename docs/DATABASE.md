# OkayNAuto database

Generated from the live PostgreSQL database by `php artisan okaynauto:schema-doc` on Dec 16, 2026. Do not edit by hand: change the migration, run `php artisan migrate:fresh --seed`, then run the command again.

38 application tables. Laravel's own tables (cache, cache_locks, failed_jobs, job_batches, jobs, migrations, sessions, password_reset_tokens) are left out: they are framework plumbing, not store data. Sessions and cache are kept in files, not in these tables.

## Conventions

- Every table has an `id` primary key unless noted; foreign keys end in `_id` or name the role (`received_by`, `created_by` → `users`).
- Money is `numeric(12,2)`, in pesos. Times are `timestamp` in Asia/Manila time.
- Statuses are short text checked by a CHECK constraint (the allowed values are listed under each table) and mirrored by a PHP enum in `app/Enums`.
- Business records are never deleted: sales are cancelled, payments are voided, suppliers are deactivated. Every change writes `audit_logs`.
- Stock changes only by adding a `stock_movements` row; `products.stock` is the running total.
- Document numbers (SR-0168, OR-0053, PO-0062, ...) are the row `id` with a prefix; `document_sequences` hands them out.

## Modules

| Module | Tables |
|---|---|
| Administration (phases 0 and 5) | [`users`](#users), [`sign_in_attempts`](#sign_in_attempts), [`role_permissions`](#role_permissions), [`settings`](#settings), [`audit_logs`](#audit_logs), [`document_sequences`](#document_sequences), [`backups`](#backups), [`backup_restores`](#backup_restores), [`backup_schedule`](#backup_schedule) |
| Inventory (phase 1) | [`categories`](#categories), [`products`](#products), [`product_conversions`](#product_conversions), [`product_prices`](#product_prices), [`stock_movements`](#stock_movements), [`stock_counts`](#stock_counts), [`stock_count_lines`](#stock_count_lines), [`stock_alerts`](#stock_alerts) |
| Suppliers (phases 1 and 2) | [`suppliers`](#suppliers), [`supplier_agents`](#supplier_agents), [`supplier_products`](#supplier_products), [`supplier_invoices`](#supplier_invoices), [`supplier_payments`](#supplier_payments) |
| Purchasing (phase 2) | [`purchase_orders`](#purchase_orders), [`purchase_order_lines`](#purchase_order_lines), [`deliveries`](#deliveries), [`delivery_lines`](#delivery_lines), [`supplier_returns`](#supplier_returns), [`supplier_return_lines`](#supplier_return_lines) |
| Sales (phase 3) | [`sales`](#sales), [`sale_items`](#sale_items), [`sale_releases`](#sale_releases), [`sale_returns`](#sale_returns), [`sale_return_items`](#sale_return_items) |
| Customers & Billing (phases 3 and 4) | [`customers`](#customers), [`customer_payments`](#customer_payments), [`customer_payment_corrections`](#customer_payment_corrections), [`customer_refunds`](#customer_refunds), [`statement_corrections`](#statement_corrections) |

## Entity-relationship diagram

Keys only; the columns are listed per table below. `||--o{` is one-to-many with a required foreign key, `|o--o{` one-to-many with an optional one.

```mermaid
erDiagram
    audit_logs {
        bigint id PK
        bigint user_id FK
    }
    backup_restores {
        bigint id PK
        bigint backup_id FK
        bigint safety_backup_id FK
        bigint restored_by FK
    }
    backup_schedule {
        smallint id PK
        bigint updated_by FK
    }
    backups {
        bigint id PK
        bigint created_by FK
    }
    categories {
        bigint id PK
        bigint created_by FK
    }
    customer_payment_corrections {
        bigint id PK
        bigint customer_payment_id FK
        bigint corrected_by FK
    }
    customer_payments {
        bigint id PK
        bigint customer_id FK
        bigint received_by FK
        bigint voided_by FK
    }
    customer_refunds {
        bigint id PK
        bigint customer_id FK
        bigint refunded_by FK
    }
    customers {
        bigint id PK
        bigint approved_by FK
        bigint added_by FK
        bigint credit_exception_by FK
    }
    deliveries {
        bigint id PK
        bigint purchase_order_id FK
        bigint received_by FK
    }
    delivery_lines {
        bigint id PK
        bigint delivery_id FK
        bigint product_id FK
    }
    document_sequences {
        varchar_10_ prefix PK
    }
    product_conversions {
        bigint id PK
        bigint product_id FK
    }
    product_prices {
        bigint id PK
        bigint product_id FK
        bigint user_id FK
    }
    products {
        bigint id PK
        bigint category_id FK
        bigint created_by FK
        bigint updated_by FK
    }
    purchase_order_lines {
        bigint id PK
        bigint purchase_order_id FK
        bigint product_id FK
    }
    purchase_orders {
        bigint id PK
        bigint supplier_id FK
        bigint ordered_by FK
        bigint cancelled_by FK
    }
    role_permissions {
        varchar_20_ role PK
        varchar_40_ permission PK
        bigint updated_by FK
    }
    sale_items {
        bigint id PK
        bigint sale_id FK
        bigint product_id FK
    }
    sale_releases {
        bigint id PK
        bigint sale_id FK
        bigint product_id FK
        bigint released_by FK
    }
    sale_return_items {
        bigint id PK
        bigint sale_return_id FK
        bigint product_id FK
    }
    sale_returns {
        bigint id PK
        bigint sale_id FK
        bigint processed_by FK
    }
    sales {
        bigint id PK
        bigint customer_id FK
        bigint cashier_id FK
        bigint discount_approved_by FK
        bigint cancel_requested_by FK
        bigint cancel_decided_by FK
    }
    settings {
        varchar_20_ section PK
        bigint updated_by FK
    }
    sign_in_attempts {
        bigint id PK
        bigint user_id FK
    }
    statement_corrections {
        bigint id PK
        bigint customer_id FK
        bigint corrected_by FK
    }
    stock_alerts {
        bigint id PK
        bigint product_id FK
        bigint stock_movement_id FK
    }
    stock_count_lines {
        bigint id PK
        bigint stock_count_id FK
        bigint product_id FK
    }
    stock_counts {
        bigint id PK
        bigint counted_by FK
    }
    stock_movements {
        bigint id PK
        bigint product_id FK
        bigint user_id FK
    }
    supplier_agents {
        bigint id PK
        bigint supplier_id FK
    }
    supplier_invoices {
        bigint id PK
        bigint delivery_id FK
        bigint supplier_id FK
    }
    supplier_payments {
        bigint id PK
        bigint supplier_invoice_id FK
        bigint recorded_by FK
        bigint voided_by FK
    }
    supplier_products {
        bigint supplier_id PK,FK
        bigint product_id PK,FK
        bigint updated_by FK
    }
    supplier_return_lines {
        bigint id PK
        bigint supplier_return_id FK
        bigint product_id FK
    }
    supplier_returns {
        bigint id PK
        bigint delivery_id FK
        bigint returned_by FK
        bigint replaced_by FK
    }
    suppliers {
        bigint id PK
        bigint created_by FK
        bigint updated_by FK
    }
    users {
        bigint id PK
        bigint deactivated_by FK
        bigint created_by FK
    }
    users |o--o{ audit_logs : "user_id"
    backups |o--o{ backup_restores : "backup_id"
    users ||--o{ backup_restores : "restored_by"
    backups |o--o{ backup_restores : "safety_backup_id"
    users |o--o{ backup_schedule : "updated_by"
    users |o--o{ backups : "created_by"
    users |o--o{ categories : "created_by"
    users ||--o{ customer_payment_corrections : "corrected_by"
    customer_payments ||--o{ customer_payment_corrections : "customer_payment_id"
    customers ||--o{ customer_payments : "customer_id"
    users ||--o{ customer_payments : "received_by"
    users |o--o{ customer_payments : "voided_by"
    customers ||--o{ customer_refunds : "customer_id"
    users ||--o{ customer_refunds : "refunded_by"
    users |o--o{ customers : "added_by"
    users |o--o{ customers : "approved_by"
    users |o--o{ customers : "credit_exception_by"
    purchase_orders ||--o{ deliveries : "purchase_order_id"
    users ||--o{ deliveries : "received_by"
    deliveries ||--o{ delivery_lines : "delivery_id"
    products ||--o{ delivery_lines : "product_id"
    products ||--o{ product_conversions : "product_id"
    products ||--o{ product_prices : "product_id"
    users |o--o{ product_prices : "user_id"
    categories ||--o{ products : "category_id"
    users |o--o{ products : "created_by"
    users |o--o{ products : "updated_by"
    products ||--o{ purchase_order_lines : "product_id"
    purchase_orders ||--o{ purchase_order_lines : "purchase_order_id"
    users |o--o{ purchase_orders : "cancelled_by"
    users ||--o{ purchase_orders : "ordered_by"
    suppliers ||--o{ purchase_orders : "supplier_id"
    users |o--o{ role_permissions : "updated_by"
    products ||--o{ sale_items : "product_id"
    sales ||--o{ sale_items : "sale_id"
    products ||--o{ sale_releases : "product_id"
    users ||--o{ sale_releases : "released_by"
    sales ||--o{ sale_releases : "sale_id"
    products ||--o{ sale_return_items : "product_id"
    sale_returns ||--o{ sale_return_items : "sale_return_id"
    users ||--o{ sale_returns : "processed_by"
    sales ||--o{ sale_returns : "sale_id"
    users |o--o{ sales : "cancel_decided_by"
    users |o--o{ sales : "cancel_requested_by"
    users ||--o{ sales : "cashier_id"
    customers |o--o{ sales : "customer_id"
    users |o--o{ sales : "discount_approved_by"
    users |o--o{ settings : "updated_by"
    users |o--o{ sign_in_attempts : "user_id"
    users ||--o{ statement_corrections : "corrected_by"
    customers ||--o{ statement_corrections : "customer_id"
    products ||--o{ stock_alerts : "product_id"
    stock_movements |o--o{ stock_alerts : "stock_movement_id"
    products ||--o{ stock_count_lines : "product_id"
    stock_counts ||--o{ stock_count_lines : "stock_count_id"
    users ||--o{ stock_counts : "counted_by"
    products ||--o{ stock_movements : "product_id"
    users |o--o{ stock_movements : "user_id"
    suppliers ||--o{ supplier_agents : "supplier_id"
    deliveries ||--o| supplier_invoices : "delivery_id"
    suppliers ||--o{ supplier_invoices : "supplier_id"
    users ||--o{ supplier_payments : "recorded_by"
    supplier_invoices ||--o{ supplier_payments : "supplier_invoice_id"
    users |o--o{ supplier_payments : "voided_by"
    products ||--o{ supplier_products : "product_id"
    suppliers ||--o{ supplier_products : "supplier_id"
    users |o--o{ supplier_products : "updated_by"
    products ||--o{ supplier_return_lines : "product_id"
    supplier_returns ||--o{ supplier_return_lines : "supplier_return_id"
    deliveries ||--o{ supplier_returns : "delivery_id"
    users |o--o{ supplier_returns : "replaced_by"
    users ||--o{ supplier_returns : "returned_by"
    users |o--o{ suppliers : "created_by"
    users |o--o{ suppliers : "updated_by"
    users |o--o{ users : "created_by"
    users |o--o{ users : "deactivated_by"
```

## Administration (phases 0 and 5)

### users

A staff account (owner, cashier, inventory) and its sign-in state.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `name` | varchar(80) |  |  |  |
| `username` | varchar(30) |  |  | UQ |
| `role` | varchar(20) |  |  |  |
| `status` | varchar(10) |  | `'active'` |  |
| `phone` | varchar(30) | yes |  |  |
| `email` | varchar(120) | yes |  |  |
| `notes` | varchar(500) | yes |  |  |
| `password` | varchar(255) |  |  |  |
| `must_change_password` | boolean |  | `false` |  |
| `password_changed_at` | timestamp | yes |  |  |
| `failed_attempts` | smallint |  | `'0'` |  |
| `locked_at` | timestamp | yes |  |  |
| `deactivated_at` | timestamp | yes |  |  |
| `deactivated_by` | bigint | yes |  | FK → `users` |
| `deactivation_reason` | varchar(255) | yes |  |  |
| `last_login_at` | timestamp | yes |  |  |
| `last_login_device` | varchar(80) | yes |  |  |
| `created_by` | bigint | yes |  | FK → `users` |
| `remember_token` | varchar(100) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Indexes:
- `CREATE INDEX users_role_status_index (role, status)`

Triggers:
- `users_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)

### sign_in_attempts

One sign-in try, successful or not (the sign-in history and the lock after 5 wrong tries).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `user_id` | bigint | yes |  | FK → `users` |
| `username` | varchar(50) |  |  |  |
| `result` | varchar(20) |  |  |  |
| `ip` | varchar(45) | yes |  |  |
| `device` | varchar(80) | yes |  |  |
| `at` | timestamp |  | `CURRENT_TIMESTAMP` |  |

Indexes:
- `CREATE INDEX sign_in_attempts_user_id_at_index (user_id, at)`

### role_permissions

The level (allowed, owner approval, no access) one role has for one permission.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `role` | varchar(20) |  |  | PK |
| `permission` | varchar(40) |  |  | PK |
| `level` | varchar(10) |  |  |  |
| `updated_by` | bigint | yes |  | FK → `users` |
| `updated_at` | timestamp | yes |  |  |

Triggers:
- `role_permissions_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)

### settings

One Settings section (store, sales, pricing, billing, inventory, security) as JSON values.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `section` | varchar(20) |  |  | PK |
| `values` | jsonb |  |  |  |
| `updated_by` | bigint | yes |  | FK → `users` |
| `updated_at` | timestamp | yes |  |  |

Triggers:
- `settings_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)

### audit_logs

One audited action: who, when, what, before/after, reason. Cannot be changed or deleted (trigger).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `at` | timestamp |  | `CURRENT_TIMESTAMP` |  |
| `user_id` | bigint | yes |  | FK → `users` |
| `module` | varchar(40) |  |  |  |
| `event` | varchar(20) |  |  |  |
| `action` | varchar(120) |  |  |  |
| `reference` | varchar(80) | yes |  |  |
| `description` | text | yes |  |  |
| `changes` | jsonb | yes |  |  |
| `reason` | varchar(500) | yes |  |  |
| `ip` | varchar(45) | yes |  |  |
| `device` | varchar(80) | yes |  |  |

Indexes:
- `CREATE INDEX audit_logs_at_index (at)`
- `CREATE INDEX audit_logs_reference_index (reference)`
- `CREATE INDEX audit_logs_user_id_at_index (user_id, at)`

Triggers:
- `audit_logs_read_only` (BEFORE UPDATE OR DELETE)

### document_sequences

The last number used for one document prefix (SR, PO, OR, ...), so numbers never repeat.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `prefix` | varchar(10) |  |  | PK |
| `last_number` | integer |  | `0` |  |

### backups

One backup file (pg_dump), including failed attempts.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `file_name` | varchar(120) |  |  | UQ |
| `type` | varchar(20) |  |  |  |
| `status` | varchar(10) |  |  |  |
| `size_bytes` | bigint | yes |  |  |
| `started_at` | timestamp |  |  |  |
| `finished_at` | timestamp | yes |  |  |
| `usb_copied_at` | timestamp | yes |  |  |
| `error` | varchar(500) | yes |  |  |
| `note` | varchar(500) | yes |  |  |
| `created_by` | bigint | yes |  | FK → `users` |
| `folder` | varchar(255) | yes |  |  |

Checks:
- `CHECK (((finished_at IS NULL) OR (finished_at >= started_at)))`
- `CHECK (((((status)::text = 'completed'::text) AND (size_bytes IS NOT NULL) AND (finished_at IS NOT NULL) AND (error IS NULL)) OR (((status)::text = 'failed'::text) AND (error IS NOT NULL))))`
- `CHECK (((type)::text = ANY ((ARRAY['automatic'::character varying, 'manual'::character varying, 'before_restore'::character varying])::text[])))`

Indexes:
- `CREATE INDEX backups_started_at_index (started_at)`

### backup_restores

One restore: which backup or uploaded file, the safety copy made first, who and why.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `backup_id` | bigint | yes |  | FK → `backups` |
| `file_name` | varchar(120) |  |  |  |
| `backup_taken_at` | timestamp | yes |  |  |
| `safety_backup_id` | bigint | yes |  | FK → `backups` |
| `reason` | varchar(500) |  |  |  |
| `status` | varchar(10) |  |  |  |
| `error` | varchar(500) | yes |  |  |
| `started_at` | timestamp |  |  |  |
| `finished_at` | timestamp | yes |  |  |
| `restored_by` | bigint |  |  | FK → `users` |

Checks:
- `CHECK ((((status)::text = 'completed'::text) OR (((status)::text = 'failed'::text) AND (error IS NOT NULL))))`

Indexes:
- `CREATE INDEX backup_restores_started_at_index (started_at)`

### backup_schedule

The daily automatic backup settings (always one row).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | smallint |  | `'1'` | PK |
| `enabled` | boolean |  | `true` |  |
| `run_at` | time |  | `'19:00:00'` |  |
| `keep` | smallint |  | `'14'` |  |
| `location` | varchar(255) |  |  |  |
| `copy_to_usb` | boolean |  | `false` |  |
| `usb_location` | varchar(255) | yes |  |  |
| `updated_by` | bigint | yes |  | FK → `users` |
| `updated_at` | timestamp | yes |  |  |

Checks:
- `CHECK (((keep >= 1) AND (keep <= 365)))`
- `CHECK ((id = 1))`
- `CHECK (((NOT copy_to_usb) OR (usb_location IS NOT NULL)))`

## Inventory (phase 1)

### categories

A product category.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `name` | varchar(60) |  |  |  |
| `created_by` | bigint | yes |  | FK → `users` |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Indexes:
- `CREATE UNIQUE INDEX categories_name_unique (lower((name)::text))`

### products

A product sold in the store, with its current stock, cost and selling price.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `sku` | varchar(40) |  |  |  |
| `name` | varchar(120) |  |  |  |
| `category_id` | bigint |  |  | FK → `categories` |
| `brand` | varchar(60) | yes |  |  |
| `unit` | varchar(20) |  |  |  |
| `cost` | numeric(12,2) |  |  |  |
| `markup` | smallint |  |  |  |
| `stock` | integer |  | `0` |  |
| `created_by` | bigint | yes |  | FK → `users` |
| `updated_by` | bigint | yes |  | FK → `users` |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `low_stock_level` | integer |  | `5` |  |

Checks:
- `CHECK ((cost >= (0)::numeric))`
- `CHECK (((low_stock_level >= 0) AND (low_stock_level <= 100000)))`
- `CHECK ((stock >= 0))`

Indexes:
- `CREATE INDEX products_category_id_index (category_id)`
- `CREATE UNIQUE INDEX products_sku_unique (lower((sku)::text))`

Triggers:
- `products_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)

### product_conversions

A pack unit of a product, e.g. 1 box = 12 bottles.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `product_id` | bigint |  |  | FK → `products` |
| `unit` | varchar(20) |  |  |  |
| `quantity` | integer |  |  |  |

### product_prices

One price change of a product (price history).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `product_id` | bigint |  |  | FK → `products` |
| `at` | timestamp |  |  |  |
| `change` | varchar(40) |  |  |  |
| `note` | varchar(255) | yes |  |  |
| `cost` | numeric(12,2) |  |  |  |
| `markup` | smallint |  |  |  |
| `price` | numeric(12,2) |  |  |  |
| `user_id` | bigint | yes |  | FK → `users` |

Indexes:
- `CREATE INDEX product_prices_product_id_at_index (product_id, at)`

### stock_movements

One change to a product's stock (sale, delivery, return, adjustment, count). Read-only (trigger).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `product_id` | bigint |  |  | FK → `products` |
| `at` | timestamp |  |  |  |
| `type` | varchar(20) |  |  |  |
| `source` | varchar(40) |  |  |  |
| `reference` | varchar(40) |  |  |  |
| `quantity` | integer |  |  |  |
| `unit_cost` | numeric(12,2) | yes |  |  |
| `notes` | varchar(255) | yes |  |  |
| `user_id` | bigint | yes |  | FK → `users` |

Checks:
- `CHECK ((quantity <> 0))`

Indexes:
- `CREATE INDEX stock_movements_at_index (at)`
- `CREATE INDEX stock_movements_product_id_at_index (product_id, at)`
- `CREATE INDEX stock_movements_reference_index (reference)`

Triggers:
- `stock_movement_apply` (AFTER INSERT)
- `stock_movement_fill` (BEFORE INSERT)
- `stock_movements_read_only` (BEFORE UPDATE OR DELETE)

### stock_counts

A physical count session.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `date` | date |  |  |  |
| `scope` | varchar(120) |  |  |  |
| `counted_by` | bigint |  |  | FK → `users` |
| `status` | varchar(20) |  |  |  |
| `started_at` | timestamp | yes |  |  |
| `completed_at` | timestamp | yes |  |  |
| `notes` | varchar(255) | yes |  |  |

### stock_count_lines

One product counted in a physical count, with its variance.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `stock_count_id` | bigint |  |  | FK → `stock_counts` |
| `product_id` | bigint |  |  | FK → `products` |
| `recorded` | integer |  |  |  |
| `counted` | integer | yes |  |  |
| `unit_cost` | numeric(12,2) |  |  |  |

### stock_alerts

A product that dropped to its own low-stock level (products.low_stock_level); resolved when restocked.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `product_id` | bigint |  |  | FK → `products` |
| `stock_movement_id` | bigint | yes |  | FK → `stock_movements` |
| `stock` | integer |  |  |  |
| `low_stock_level` | integer |  |  |  |
| `raised_at` | timestamp |  | `CURRENT_TIMESTAMP` |  |
| `resolved_at` | timestamp | yes |  |  |

Indexes:
- `CREATE UNIQUE INDEX stock_alerts_one_open (product_id) WHERE (resolved_at IS NULL)`
- `CREATE INDEX stock_alerts_product_id_resolved_at_index (product_id, resolved_at)`

## Suppliers (phases 1 and 2)

### suppliers

A supplier and its payment terms (30 to 120 days).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `code` | varchar(10) |  |  | UQ |
| `name` | varchar(120) |  |  |  |
| `payment_term` | varchar(10) |  |  |  |
| `status` | varchar(10) |  |  |  |
| `phone` | varchar(30) |  |  |  |
| `email` | varchar(120) | yes |  |  |
| `address` | varchar(255) | yes |  |  |
| `tin` | varchar(20) | yes |  |  |
| `since` | date |  |  |  |
| `notes` | varchar(500) | yes |  |  |
| `created_by` | bigint | yes |  | FK → `users` |
| `updated_by` | bigint | yes |  | FK → `users` |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### supplier_agents

A sales agent of a supplier.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `supplier_id` | bigint |  |  | FK → `suppliers` |
| `name` | varchar(80) |  |  |  |
| `role` | varchar(60) | yes |  |  |
| `phone` | varchar(30) | yes |  |  |
| `messenger` | varchar(80) | yes |  |  |
| `is_primary` | boolean |  | `false` |  |
| `position` | smallint |  | `'0'` |  |

### supplier_products

A product a supplier sells: listed with no cost (from the product form), with a quote, or taken off its list. Delivered costs come from delivery_lines.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `supplier_id` | bigint |  |  | PK, FK → `suppliers` |
| `product_id` | bigint |  |  | PK, FK → `products` |
| `quoted_cost` | numeric(12,2) | yes |  |  |
| `quoted_on` | date | yes |  |  |
| `removed_at` | timestamp | yes |  |  |
| `updated_by` | bigint | yes |  | FK → `users` |
| `updated_at` | timestamp | yes |  |  |

### supplier_invoices

A supplier invoice (one per delivery) in Accounts Payable.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `delivery_id` | bigint |  |  | FK → `deliveries`, UQ |
| `supplier_id` | bigint |  |  | FK → `suppliers` |
| `invoice` | varchar(40) |  |  |  |
| `invoice_date` | date |  |  |  |
| `amount` | numeric(12,2) |  |  |  |
| `adjustment_note` | varchar(120) | yes |  |  |

Checks:
- `CHECK ((amount >= (0)::numeric))`

Indexes:
- `CREATE UNIQUE INDEX supplier_invoices_number_unique (supplier_id, lower((invoice)::text))`
- `CREATE INDEX supplier_invoices_supplier_id_invoice_date_index (supplier_id, invoice_date)`

Triggers:
- `supplier_invoices_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)

### supplier_payments

A check paid against a supplier invoice (voided, never deleted).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `supplier_invoice_id` | bigint |  |  | FK → `supplier_invoices` |
| `paid_on` | date |  |  |  |
| `amount` | numeric(12,2) |  |  |  |
| `method` | varchar(20) |  |  |  |
| `reference` | varchar(40) |  |  |  |
| `note` | varchar(255) | yes |  |  |
| `recorded_by` | bigint |  |  | FK → `users` |
| `recorded_at` | timestamp |  |  |  |
| `status` | varchar(10) |  | `'posted'` |  |
| `voided_at` | timestamp | yes |  |  |
| `voided_by` | bigint | yes |  | FK → `users` |
| `void_reason` | varchar(255) | yes |  |  |

Checks:
- `CHECK ((amount > (0)::numeric))`
- `CHECK ((((status)::text = ANY ((ARRAY['posted'::character varying, 'voided'::character varying])::text[])) AND (((status)::text = 'posted'::text) OR ((voided_at IS NOT NULL) AND (void_reason IS NOT NULL)))))`

Indexes:
- `CREATE INDEX supplier_payments_supplier_invoice_id_index (supplier_invoice_id)`

Triggers:
- `supplier_payment_guard` (BEFORE INSERT OR UPDATE)
- `supplier_payments_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)

## Purchasing (phase 2)

### purchase_orders

An order sent to a supplier.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `supplier_id` | bigint |  |  | FK → `suppliers` |
| `date` | date |  |  |  |
| `ordered_at` | timestamp |  |  |  |
| `expected` | date | yes |  |  |
| `notes` | varchar(500) | yes |  |  |
| `ordered_by` | bigint |  |  | FK → `users` |
| `cancelled_at` | timestamp | yes |  |  |
| `cancelled_by` | bigint | yes |  | FK → `users` |
| `cancel_reason` | varchar(255) | yes |  |  |

Indexes:
- `CREATE INDEX purchase_orders_supplier_id_date_index (supplier_id, date)`

### purchase_order_lines

One product ordered on a purchase order.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `purchase_order_id` | bigint |  |  | FK → `purchase_orders`, UQ (purchase_order_id, product_id) |
| `product_id` | bigint |  |  | FK → `products`, UQ (purchase_order_id, product_id) |
| `quantity` | integer |  |  |  |
| `unit_cost` | numeric(12,2) |  |  |  |

Checks:
- `CHECK (((quantity > 0) AND (unit_cost > (0)::numeric)))`

### deliveries

One delivery received against a purchase order.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `purchase_order_id` | bigint |  |  | FK → `purchase_orders` |
| `received_at` | timestamp |  |  |  |
| `received_by` | bigint |  |  | FK → `users` |
| `notes` | varchar(500) | yes |  |  |
| `created_at` | timestamp |  | `CURRENT_TIMESTAMP` |  |

Indexes:
- `CREATE INDEX deliveries_purchase_order_id_index (purchase_order_id)`
- `CREATE INDEX deliveries_received_at_index (received_at)`

Triggers:
- `delivery_guard` (BEFORE INSERT OR UPDATE)

### delivery_lines

One product in a delivery: accepted, rejected (with a reason) and its cost.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `delivery_id` | bigint |  |  | FK → `deliveries`, UQ (delivery_id, product_id) |
| `product_id` | bigint |  |  | FK → `products`, UQ (delivery_id, product_id) |
| `accepted` | integer |  |  |  |
| `rejected` | integer |  | `0` |  |
| `reject_reason` | varchar(20) | yes |  |  |
| `unit_cost` | numeric(12,2) |  |  |  |

Checks:
- `CHECK ((((accepted + rejected) > 0) AND (unit_cost > (0)::numeric) AND ((rejected = 0) OR (reject_reason IS NOT NULL))))`

### supplier_returns

Items sent back to a supplier from a delivery, for replacement or credit.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `delivery_id` | bigint |  |  | FK → `deliveries` |
| `returned_at` | timestamp |  |  |  |
| `returned_by` | bigint |  |  | FK → `users` |
| `resolution` | varchar(12) |  |  |  |
| `reason` | varchar(255) |  |  |  |
| `replaced_at` | timestamp | yes |  |  |
| `replaced_by` | bigint | yes |  | FK → `users` |

Checks:
- `CHECK ((((resolution)::text = ANY ((ARRAY['replacement'::character varying, 'credit'::character varying])::text[])) AND ((replaced_at IS NULL) OR ((resolution)::text = 'replacement'::text))))`

Indexes:
- `CREATE INDEX supplier_returns_delivery_id_index (delivery_id)`

### supplier_return_lines

One product in a supplier return.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `supplier_return_id` | bigint |  |  | FK → `supplier_returns`, UQ (supplier_return_id, product_id) |
| `product_id` | bigint |  |  | FK → `products`, UQ (supplier_return_id, product_id) |
| `quantity` | integer |  |  |  |
| `unit_cost` | numeric(12,2) |  |  |  |

Checks:
- `CHECK ((quantity > 0))`

## Sales (phase 3)

### sales

One receipt (cash or credit), with its discount and cancellation state.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `sold_at` | timestamp |  |  |  |
| `customer_id` | bigint | yes |  | FK → `customers` |
| `payment_type` | varchar(10) |  |  |  |
| `cashier_id` | bigint |  |  | FK → `users` |
| `tendered` | numeric(12,2) | yes |  |  |
| `discount` | numeric(12,2) |  | `'0'` |  |
| `discount_reason` | varchar(120) | yes |  |  |
| `discount_approved_by` | bigint | yes |  | FK → `users` |
| `cancel_requested_at` | timestamp | yes |  |  |
| `cancel_requested_by` | bigint | yes |  | FK → `users` |
| `cancel_reason` | varchar(255) | yes |  |  |
| `cancel_decided_at` | timestamp | yes |  |  |
| `cancel_decided_by` | bigint | yes |  | FK → `users` |
| `cancel_approved` | boolean | yes |  |  |
| `cancel_decision_reason` | varchar(255) | yes |  |  |
| `item_count` | integer |  | `0` |  |
| `subtotal` | numeric(12,2) |  | `0` |  |
| `cost` | numeric(12,2) |  | `0` |  |

Checks:
- `CHECK (((cancel_decided_at IS NULL) OR ((cancel_requested_at IS NOT NULL) AND (cancel_approved IS NOT NULL))))`
- `CHECK ((((payment_type)::text = 'cash'::text) OR (customer_id IS NOT NULL)))`
- `CHECK (((discount >= (0)::numeric) AND ((discount = (0)::numeric) OR (discount_reason IS NOT NULL))))`
- `CHECK (((payment_type)::text = ANY ((ARRAY['cash'::character varying, 'credit'::character varying])::text[])))`

Indexes:
- `CREATE INDEX sales_cancel_waiting_index (id) WHERE ((cancel_requested_at IS NOT NULL) AND (cancel_decided_at IS NULL))`
- `CREATE INDEX sales_credit_index (sold_at, id) WHERE ((payment_type)::text = 'credit'::text)`
- `CREATE INDEX sales_customer_id_sold_at_index (customer_id, sold_at)`
- `CREATE INDEX sales_sold_at_id_index (sold_at DESC, id DESC)`
- `CREATE INDEX sales_sold_at_index (sold_at)`

Triggers:
- `sale_guard` (BEFORE INSERT OR UPDATE)
- `sales_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)

### sale_items

One product on a receipt, with its unit price and unit cost at the time of sale.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `sale_id` | bigint |  |  | FK → `sales`, UQ (sale_id, product_id) |
| `product_id` | bigint |  |  | FK → `products`, UQ (sale_id, product_id) |
| `quantity` | integer |  |  |  |
| `unit_price` | numeric(12,2) |  |  |  |
| `unit_cost` | numeric(12,2) |  |  |  |
| `released` | integer |  |  |  |

Checks:
- `CHECK (((quantity > 0) AND (unit_price >= (0)::numeric) AND (unit_cost >= (0)::numeric) AND (released <= quantity)))`

Indexes:
- `CREATE INDEX sale_items_pending_index (sale_id) INCLUDE (quantity, released) WHERE (released < quantity)`
- `CREATE INDEX sale_items_product_id_index (product_id)`
- `CREATE INDEX sale_items_totals_index (sale_id) INCLUDE (quantity, unit_price, unit_cost, product_id)`

Triggers:
- `sale_items_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)
- `sale_items_totals` (AFTER INSERT OR UPDATE OR DELETE)

### sale_releases

Pending items handed over later, when stock arrived.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `sale_id` | bigint |  |  | FK → `sales` |
| `product_id` | bigint |  |  | FK → `products` |
| `quantity` | integer |  |  |  |
| `released_at` | timestamp |  |  |  |
| `released_by` | bigint |  |  | FK → `users` |

Checks:
- `CHECK ((quantity > 0))`

Indexes:
- `CREATE INDEX sale_releases_sale_id_index (sale_id)`

### sale_returns

A return or exchange against a receipt.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `sale_id` | bigint |  |  | FK → `sales` |
| `returned_at` | timestamp |  |  |  |
| `processed_by` | bigint |  |  | FK → `users` |
| `reason` | varchar(255) |  |  |  |
| `owner_approved` | boolean |  | `false` |  |

Indexes:
- `CREATE INDEX sale_returns_returned_at_index (returned_at)`
- `CREATE INDEX sale_returns_sale_id_index (sale_id)`

### sale_return_items

One product returned, and whether it went back into stock.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `sale_return_id` | bigint |  |  | FK → `sale_returns`, UQ (sale_return_id, product_id) |
| `product_id` | bigint |  |  | FK → `products`, UQ (sale_return_id, product_id) |
| `quantity` | integer |  |  |  |
| `condition` | varchar(10) |  |  |  |
| `resolution` | varchar(10) |  |  |  |

Checks:
- `CHECK (((quantity > 0) AND ((condition)::text = ANY ((ARRAY['sellable'::character varying, 'damaged'::character varying])::text[])) AND ((resolution)::text = ANY ((ARRAY['refund'::character varying, 'exchange'::character varying])::text[]))))`

## Customers & Billing (phases 3 and 4)

### customers

A trusted customer allowed to buy on credit (walk-ins are not stored).

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `name` | varchar(120) |  |  |  |
| `contact_person` | varchar(80) | yes |  |  |
| `phone` | varchar(30) |  |  |  |
| `address` | varchar(255) | yes |  |  |
| `notes` | varchar(500) | yes |  |  |
| `approved_on` | date |  |  |  |
| `approved_by` | bigint | yes |  | FK → `users` |
| `added_by` | bigint | yes |  | FK → `users` |
| `credit_exception_at` | timestamp | yes |  |  |
| `credit_exception_by` | bigint | yes |  | FK → `users` |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Indexes:
- `CREATE UNIQUE INDEX customers_name_unique (lower((name)::text))`

Triggers:
- `customers_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)

### customer_payments

A payment received (official receipt, OR); applied to the oldest receipts first.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `customer_id` | bigint |  |  | FK → `customers` |
| `paid_on` | date |  |  |  |
| `amount` | numeric(12,2) |  |  |  |
| `method` | varchar(10) |  |  |  |
| `reference_no` | varchar(40) | yes |  |  |
| `notes` | varchar(500) | yes |  |  |
| `received_by` | bigint |  |  | FK → `users` |
| `recorded_at` | timestamp |  | `CURRENT_TIMESTAMP` |  |
| `status` | varchar(10) |  | `'posted'` |  |
| `voided_at` | timestamp | yes |  |  |
| `voided_by` | bigint | yes |  | FK → `users` |
| `void_reason` | varchar(255) | yes |  |  |

Checks:
- `CHECK ((((status)::text = 'posted'::text) OR (((status)::text = 'voided'::text) AND (voided_at IS NOT NULL) AND (void_reason IS NOT NULL))))`
- `CHECK (((amount > (0)::numeric) AND ((((method)::text = 'cash'::text) AND (reference_no IS NULL)) OR (((method)::text = 'check'::text) AND (reference_no IS NOT NULL)))))`

Indexes:
- `CREATE INDEX customer_payments_customer_id_paid_on_index (customer_id, paid_on)`
- `CREATE INDEX customer_payments_customer_index (customer_id, paid_on)`

Triggers:
- `customer_payment_guard` (BEFORE INSERT OR UPDATE)
- `customer_payments_audit_direct` (AFTER INSERT OR UPDATE OR DELETE)

### customer_payment_corrections

One correction of a payment: what it said before and after.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `customer_payment_id` | bigint |  |  | FK → `customer_payments` |
| `old_amount` | numeric(12,2) |  |  |  |
| `old_method` | varchar(10) |  |  |  |
| `old_reference_no` | varchar(40) | yes |  |  |
| `new_amount` | numeric(12,2) |  |  |  |
| `new_method` | varchar(10) |  |  |  |
| `new_reference_no` | varchar(40) | yes |  |  |
| `reason` | varchar(255) |  |  |  |
| `corrected_by` | bigint |  |  | FK → `users` |
| `corrected_at` | timestamp |  | `CURRENT_TIMESTAMP` |  |

Indexes:
- `CREATE INDEX customer_payment_corrections_customer_payment_id_index (customer_payment_id)`

### customer_refunds

Part of a customer's advance paid back to them.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `customer_id` | bigint |  |  | FK → `customers` |
| `refunded_on` | date |  |  |  |
| `amount` | numeric(12,2) |  |  |  |
| `method` | varchar(10) |  |  |  |
| `reference_no` | varchar(40) | yes |  |  |
| `reason` | varchar(255) |  |  |  |
| `refunded_by` | bigint |  |  | FK → `users` |
| `created_at` | timestamp |  | `CURRENT_TIMESTAMP` |  |

Checks:
- `CHECK (((amount > (0)::numeric) AND ((((method)::text = 'cash'::text) AND (reference_no IS NULL)) OR (((method)::text = 'check'::text) AND (reference_no IS NOT NULL)))))`

Indexes:
- `CREATE INDEX customer_refunds_customer_id_refunded_on_index (customer_id, refunded_on)`

### statement_corrections

The owner's correction to an issued month-end Statement of Account.

| Column | Type | Null | Default | Key |
|---|---|---|---|---|
| `id` | bigint |  | auto | PK |
| `customer_id` | bigint |  |  | FK → `customers` |
| `month` | char(7) |  |  |  |
| `statement_number` | varchar(30) |  |  |  |
| `correction` | varchar(500) |  |  |  |
| `reason` | varchar(255) |  |  |  |
| `corrected_by` | bigint |  |  | FK → `users` |
| `corrected_at` | timestamp |  | `CURRENT_TIMESTAMP` |  |

Indexes:
- `CREATE INDEX statement_corrections_customer_id_month_index (customer_id, month)`

## Stored procedures and functions

54 procedures and 28 functions. Every insert, update and delete the website makes goes through a procedure (`App\Support\Procedure::call()`); its login may only read the tables. "Definer" routines run with the table owner's rights; "Run by" lists the roles granted EXECUTE (none: called only by other routines or triggers).

### Procedures (all data changes)

| Name | Arguments | Returns | Definer | Run by |
|---|---|---|---|---|
| `audit_log_add` | p_user_id, p_module, p_event, p_action, p_reference, p_description, p_changes, p_reason, p_ip, p_device | — | yes | okn_app |
| `backup_add` | p_actor, p_file_name, p_folder, p_type, p_status, p_size_bytes, p_started_at, p_finished_at, p_usb_copied_at, p_error, p_note, INOUT p_id | — | yes | okn_owner |
| `backup_delete` | p_actor, p_id | — | yes | okn_owner |
| `backup_history_keep` | p_actor, p_backups, p_restores, p_audit | — | yes | okn_owner |
| `backup_restore_add` | p_actor, p_backup_id, p_file_name, p_backup_taken_at, p_safety_backup_id, p_reason, p_status, p_error, p_started_at, p_finished_at | — | yes | okn_owner |
| `backup_schedule_save` | p_actor, p_enabled, p_run_at, p_keep, p_location, p_copy_to_usb, p_usb_location | — | yes | okn_owner |
| `category_add` | p_actor, p_name | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `customer_add` | p_actor, p_name, p_contact_person, p_phone, p_address, p_notes, p_approved_by, INOUT p_id | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `customer_change` | p_actor, p_id, p_name, p_contact_person, p_phone, p_address, p_notes | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `customer_credit_exception_allow` | p_actor, p_id | — | yes | okn_owner |
| `customer_payment_add` | p_actor, p_id, p_customer_id, p_paid_on, p_amount, p_method, p_reference_no, p_notes | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `customer_payment_correct` | p_actor, p_id, p_amount, p_method, p_reference_no, p_reason | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `customer_payment_void` | p_actor, p_id, p_reason | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `customer_refund_add` | p_actor, p_customer_id, p_amount, p_method, p_reference_no, p_reason | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `delivery_add` | p_actor, p_id, p_order_id, p_received_at, p_notes, p_lines, p_invoice, p_invoice_date, p_invoice_amount, p_adjustment_note | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `document_number_next` | p_prefix, INOUT p_number | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `generate_sales_history` | p_total, p_from, p_until, p_credit_until, p_ledger_from, p_seed | — |  | — |
| `product_add` | p_actor, p_sku, p_name, p_category_id, p_brand, p_unit, p_cost, p_markup, p_price, p_conversions, p_low_stock_level, INOUT p_id | — | yes | okn_owner |
| `product_change` | p_actor, p_id, p_sku, p_name, p_category_id, p_brand, p_unit, p_cost, p_markup, p_price, p_conversions, p_low_stock_level, p_price_change, p_price_note | — | yes | okn_owner |
| `product_delivered_cost` | p_actor, p_delivery_id, p_product_id, p_cost, p_price, p_note, INOUT p_old_cost | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `purchase_order_add` | p_actor, p_id, p_supplier_id, p_expected, p_notes, p_lines | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `purchase_order_cancel` | p_actor, p_id, p_reason | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `remove_sales_history` | — | — |  | — |
| `role_permission_save` | p_actor, p_role, p_permission, p_level | — | yes | okn_owner |
| `row_lock` | p_table, p_ids | — | yes | okn_app |
| `sale_add` | p_actor, p_id, p_payment_type, p_customer_id, p_lines, p_tendered, p_discount, p_discount_reason, p_discount_approved_by, p_use_credit_exception | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `sale_cancel_decide` | p_actor, p_id, p_approved, p_reason | — | yes | okn_owner |
| `sale_cancel_request` | p_actor, p_id, p_reason | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `sale_release` | p_actor, p_sale_id, p_product_id, p_quantity | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `sale_return_add` | p_actor, p_id, p_sale_id, p_reason, p_owner_approved, p_items | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `setting_save` | p_actor, p_section, p_values | — | yes | okn_owner |
| `sign_in_attempt_add` | p_username, p_user_id, p_result, p_ip, p_device | — | yes | okn_app |
| `statement_correction_add` | p_actor, p_customer_id, p_month, p_number, p_correction, p_reason | — | yes | okn_owner |
| `stock_count_add` | p_actor, p_id, p_scope, p_complete, p_notes, p_lines | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `stock_post` | p_actor, p_product_id, p_type, p_source, p_reference, p_quantity, p_unit_cost, p_notes | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_add` | p_actor, p_code, p_name, p_payment_term, p_phone, p_email, p_address, p_tin, p_notes, p_agents, INOUT p_id | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_change` | p_actor, p_id, p_name, p_payment_term, p_phone, p_email, p_address, p_tin, p_notes, p_agents | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_payment_add` | p_actor, p_id, p_invoice_id, p_paid_on, p_amount, p_method, p_reference, p_note | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_payment_void` | p_actor, p_id, p_reason | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_product_link` | p_actor, p_supplier_id, p_product_id | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_product_quote` | p_actor, p_supplier_id, p_product_id, p_cost | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_product_remove` | p_actor, p_supplier_id, p_product_id | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_return_add` | p_actor, p_id, p_delivery_id, p_resolution, p_reason, p_lines | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_return_replaced` | p_actor, p_id | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `supplier_status_set` | p_actor, p_id, p_status | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `user_add` | p_actor, p_name, p_username, p_role, p_phone, p_email, p_notes, p_password_hash, p_must_change, INOUT p_id | — | yes | okn_owner |
| `user_change` | p_actor, p_id, p_name, p_username, p_role, p_phone, p_email, p_notes | — | yes | okn_owner |
| `user_deactivate` | p_actor, p_id, p_reason | — | yes | okn_owner |
| `user_password_change_own` | p_user_id, p_password_hash | — | yes | okn_cashier, okn_inventory_billing, okn_owner |
| `user_password_set` | p_actor, p_id, p_password_hash, p_must_change | — | yes | okn_owner |
| `user_reactivate` | p_actor, p_id | — | yes | okn_owner |
| `user_sign_in_failed` | p_user_id, p_max, INOUT p_locked, INOUT p_attempts | — | yes | okn_app |
| `user_sign_in_succeeded` | p_user_id, p_device, p_password_hash | — | yes | okn_app |
| `user_unlock` | p_actor, p_id | — | yes | okn_owner |

### Functions (reads, checks and triggers)

| Name | Arguments | Returns | Definer | Run by |
|---|---|---|---|---|
| `audit_direct_change` | — | `trigger` | yes | — |
| `audit_logs_read_only` | — | `trigger` |  | — |
| `credit_receipts` | p_cutoff | `TABLE(id bigint, customer_id bigint, sold_on date, amount numeric, description text)` |  | okn_app, okn_readonly |
| `delivery_guard` | — | `trigger` | yes | — |
| `okn_actor` | p_user_id, p_role | `bigint` |  | — |
| `okn_blank` | p_value | `text` |  | — |
| `okn_check_payment` | p_amount, p_method, p_reference_no | `void` |  | — |
| `okn_check_product` | p_sku, p_name, p_category_id, p_unit, p_cost, p_markup, p_price, p_conversions | `void` |  | — |
| `okn_check_supplier` | p_name, p_payment_term, p_phone, p_agents | `void` |  | — |
| `okn_fail` | p_message, p_field | `void` |  | — |
| `okn_money` | p_amount | `text` |  | — |
| `okn_password_hash` | p_hash | `text` |  | — |
| `okn_save_agents` | p_supplier_id, p_agents | `void` |  | — |
| `payment_guard` | — | `trigger` | yes | — |
| `pending_and_cancellations` | — | `TABLE(pending_sales bigint, pending_items bigint, cancel_requests bigint)` |  | okn_app, okn_readonly |
| `replication_status` | — | `TABLE(server_role text, server_address text, standby_name text, standby_address text, state text, sync_state text, behind_bytes bigint, replay_lag interval, last_reply timestamp with time zone, slot_name text, slot_active boolean, slot_wal_status text)` | yes | okn_owner, okn_readonly |
| `sale_guard` | — | `trigger` | yes | — |
| `sale_items_totals` | — | `trigger` | yes | — |
| `sale_number` | p_id | `text` |  | okn_app, okn_readonly |
| `sales_by_payment_type` | p_from, p_to | `TABLE(payment_type text, sales bigint, amount numeric)` |  | okn_app, okn_readonly |
| `sales_by_product` | p_from, p_to | `TABLE(product_id bigint, quantity bigint, sales numeric, cost numeric)` |  | okn_app, okn_readonly |
| `sales_figures` | p_from, p_to, p_by | `TABLE(part date, sales bigint, gross numeric, discounts numeric, cost numeric)` |  | okn_app, okn_readonly |
| `sales_matching` | p_q, p_type, p_status, p_from, p_to | `SETOF sales` |  | okn_app, okn_readonly |
| `search_sales` | p_q, p_type, p_status, p_from, p_to, p_limit, p_offset | `TABLE(id bigint)` |  | okn_app, okn_readonly |
| `search_sales_totals` | p_q, p_type, p_status, p_from, p_to | `TABLE(matches bigint, counted bigint, items bigint, total numeric)` |  | okn_app, okn_readonly |
| `stock_movement_apply` | — | `trigger` | yes | — |
| `stock_movement_fill` | — | `trigger` | yes | — |
| `stock_movements_read_only` | — | `trigger` |  | — |
