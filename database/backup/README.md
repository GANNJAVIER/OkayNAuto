# OkayNAuto database backup

Backup of the `okaynauto` PostgreSQL database, taken 15 December 2026.

| File | What it is |
|---|---|
| `okaynauto-2026-12-15.dump` | Full backup: structure and all data (about 22.7 MB, compressed). Restore it with `pg_restore`. |
| `okaynauto-2026-12-15-schema.sql` | Structure only, as readable SQL: tables, keys, indexes, triggers, functions, procedures and grants. No data. For reading, not for restoring. |
| `roles.sql` | Creates the database roles. Run it first, because a backup does not include roles. |

## What is in the backup

| Item | Count |
|---|---|
| Tables | 45 |
| Procedures | 54 |
| Functions | 28 |
| Triggers | 19 |
| Indexes | 101 |
| `sales` rows | 1,000,046 |
| `sale_items` rows | 1,600,974 |
| `stock_movements` rows | 25,733 |
| `products` rows | 10 |
| `customers` rows | 6 |
| `users` rows | 8 |

The sales history is sample data made with `generate_series`. It is not real store data.

## Requirements

- PostgreSQL 18 or newer. Older versions cannot read this dump.
- A PostgreSQL superuser account, such as `postgres`.

## How to restore

Run these commands from this folder. On Windows the programs are in `C:\Program Files\PostgreSQL\18\bin`.

1. Create the roles:

   ```
   psql -U postgres -d postgres -f roles.sql
   ```

2. Create an empty database owned by `okaynauto`:

   ```
   createdb -U postgres -O okaynauto okaynauto
   ```

3. Restore the backup:

   ```
   pg_restore -U postgres -d okaynauto --exit-on-error okaynauto-2026-12-15.dump
   ```

   This takes under a minute. It should finish with no errors.

4. Check the restore. The counts should match the table above:

   ```
   psql -U postgres -d okaynauto -c "select (select count(*) from sales) as sales, (select count(*) from sale_items) as sale_items"
   ```

## To run the website on the restored database

`roles.sql` creates the logins without passwords. Set them, then put the same passwords in the app's `.env` file (`DB_PASSWORD` for `okaynauto_web`, `DB_OWNER_PASSWORD` for `okaynauto`):

```
psql -U postgres -d postgres -c "\password okaynauto_web"
psql -U postgres -d postgres -c "\password okaynauto"
```

## Roles

| Role | Can log in | Purpose |
|---|---|---|
| `okaynauto` | Yes | Owns every table, function and procedure |
| `okaynauto_web` | Yes | The website's login. It switches into one staff role per request. |
| `okn_app` | No | Rights shared by all staff roles |
| `okn_owner` | No | Owner's rights |
| `okn_cashier` | No | Cashier's rights |
| `okn_inventory_billing` | No | Inventory staff's rights |
| `okn_readonly` | No | Read-only access, for reports |
| `okn_test_fixtures` | No | Used only by the automated tests |
| `okn_replica` | Yes | The standby server's login for replication (high availability) |

## How this backup was made

```
pg_dump -d okaynauto --format=custom --compress=gzip:9 --file=okaynauto-2026-12-15.dump
pg_dump -d okaynauto --schema-only --format=plain --file=okaynauto-2026-12-15-schema.sql
```

The restore was tested on 15 December 2026 into a new, empty database. It finished with no errors. The row counts, table, procedure, function, trigger and index counts, and a checksum of `sale_items` all matched the original database.
