# High availability: a standby database on laptop B

Laptop A runs the website and the main (primary) PostgreSQL database. Laptop B keeps a standby copy that PostgreSQL
updates within a second of every save (asynchronous streaming replication). If laptop A's database fails, the owner
promotes laptop B to primary and points the website at it. Failover is manual, on purpose: the store has one site,
and a person decides when laptop A is really gone.

Replication copies mistakes too, so it does not replace backups (Backup & Restore).

| | Laptop A (primary) | Laptop B (standby) |
| --- | --- | --- |
| Address on Gacis_Family Wi-Fi | 192.168.254.157 | 192.168.254.151 |
| PostgreSQL | 18, service `postgresql-x64-18`, data in `C:\Program Files\PostgreSQL\18\data` | the same |
| Role in replication | sends changes; keeps slot `laptop_b` | receives with login `okn_replica`; read-only |

The addresses come from the Wi-Fi router and change on another network (school, phone hotspot): check them with
`ipconfig` and use the new ones below.

## How it was set up (Dec 14, 2026)

On laptop A, as the database superuser:

```sql
CREATE ROLE okn_replica LOGIN REPLICATION;            -- password set with \password okn_replica, typed by the owner
SELECT pg_create_physical_replication_slot('laptop_b'); -- A keeps every change until B has it
ALTER SYSTEM SET max_slot_wal_keep_size = '4GB';        -- but never more than 4 GB while B is off
SELECT pg_reload_conf();
```

`wal_level = replica`, `max_wal_senders = 10`, `hot_standby = on` and `listen_addresses = '*'` were already
PostgreSQL 18's settings. In `pg_hba.conf` (as administrator) the local network may connect for replication and for
the website's logins, with passwords:

```
host  replication  okn_replica              192.168.0.0/16  scram-sha-256
host  replication  okn_replica              10.0.0.0/8      scram-sha-256
host  replication  okn_replica              172.16.0.0/12   scram-sha-256
host  okaynauto    okaynauto_web,okaynauto  192.168.0.0/16  scram-sha-256
host  okaynauto    okaynauto_web,okaynauto  10.0.0.0/8      scram-sha-256
host  okaynauto    okaynauto_web,okaynauto  172.16.0.0/12   scram-sha-256
```

On both laptops, Windows Firewall lets the local network reach port 5432:

```powershell
New-NetFirewallRule -DisplayName "PostgreSQL 5432 (OkayNAuto HA)" -Direction Inbound -Protocol TCP -LocalPort 5432 -RemoteAddress LocalSubnet -Action Allow -Profile Any
```

On laptop B (PowerShell as administrator), its own data was set aside and replaced by a copy of A's:

```powershell
Stop-Service postgresql-x64-18
Rename-Item "C:\Program Files\PostgreSQL\18\data" "data-before-standby"
& "C:\Program Files\PostgreSQL\18\bin\pg_basebackup.exe" -h 192.168.254.157 -p 5432 -U okn_replica -D "C:\Program Files\PostgreSQL\18\data" -R -X stream -S laptop_b -P -v
icacls "C:\Program Files\PostgreSQL\18\data" /grant "NT AUTHORITY\NetworkService:(OI)(CI)F" /T /Q
Start-Service postgresql-x64-18
```

`-R` writes `standby.signal` and the connection to A (`primary_conninfo`) into B's `postgresql.auto.conf`.
Because B is a copy of A, it has the same logins, passwords, `pg_hba.conf` and grants.

## Monitoring

- **The website:** Administration > Backup & Restore, card *Standby database*: each standby's address, how far
  behind it is, its lag and when it last answered (`replication_status()`, migration
  `2026_12_15_000700_create_replication_status.php`). Red when no standby is streaming.
- **On laptop A:**

  ```sql
  SELECT client_addr, state, sync_state, replay_lag,
         pg_size_pretty(pg_wal_lsn_diff(pg_current_wal_lsn(), replay_lsn)) AS behind
  FROM pg_stat_replication;
  SELECT slot_name, active, wal_status FROM pg_replication_slots;
  ```

- **On laptop B:**

  ```sql
  SELECT pg_is_in_recovery();                                   -- true: a standby
  SELECT status, sender_host, last_msg_receipt_time FROM pg_stat_wal_receiver;
  SELECT now() - pg_last_xact_replay_timestamp() AS behind_by;  -- time since the last change it applied
  ```

## Failover (laptop A fails)

1. **Show it is in sync.** On the website (on A), save something, for example a sale. On laptop B:
   `SELECT max(id), max(sold_at) FROM sales;` shows it at once.
2. **Fail laptop A's database.** On laptop A, PowerShell as administrator: `Stop-Service postgresql-x64-18`
   (or switch laptop A's Wi-Fi off). The website shows a database error; the Standby card cannot load.
3. **Promote laptop B.** On laptop B:

   ```powershell
   & "C:\Program Files\PostgreSQL\18\bin\psql.exe" -h ::1 -U okaynauto -d okaynauto -c "SELECT pg_promote()"
   & "C:\Program Files\PostgreSQL\18\bin\psql.exe" -h ::1 -U okaynauto -d okaynauto -c "SELECT pg_is_in_recovery()"
   ```

   The second command prints `f`: laptop B is now the primary and accepts saves.
4. **Reconnect the website.** On laptop A, in the project folder:

   ```
   php artisan okaynauto:use-database 192.168.254.151
   ```

   It checks laptop B's database is a primary (it refuses a standby that was not promoted), changes `DB_HOST` in
   `.env` and clears the cached configuration. Reload the page: the website runs on laptop B's database. Save a
   sale to show it; the Standby card now says no standby is set up.

**Never start laptop A's old database again as a primary while the website saves to laptop B:** the two would hold
different sales (split brain). Use one of the two ways back below.

## Back to normal

### After a rehearsal (throw away what was saved on laptop B)

1. Laptop A, as administrator: `Start-Service postgresql-x64-18`. A is the primary again, with its data from before
   the failure.
2. Laptop A, project folder: `php artisan okaynauto:use-database ::1`.
3. Laptop B, as administrator: make it a standby again (the slot `laptop_b` is still on A):

   ```powershell
   Stop-Service postgresql-x64-18
   Remove-Item "C:\Program Files\PostgreSQL\18\data" -Recurse -Force
   & "C:\Program Files\PostgreSQL\18\bin\pg_basebackup.exe" -h 192.168.254.157 -p 5432 -U okn_replica -D "C:\Program Files\PostgreSQL\18\data" -R -X stream -S laptop_b -P -v
   icacls "C:\Program Files\PostgreSQL\18\data" /grant "NT AUTHORITY\NetworkService:(OI)(CI)F" /T /Q
   Start-Service postgresql-x64-18
   ```

### After a real failure (keep what was saved on laptop B)

Laptop B stays the primary. When laptop A is repaired, make it B's standby: on laptop B run
`SELECT pg_create_physical_replication_slot('laptop_a');`, then on laptop A do step 3 above with
`-h 192.168.254.151 -S laptop_a`. To move the primary back to laptop A later, repeat the failover the other way
round at a quiet moment.
