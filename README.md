markdown
# Plain PHP + `mysqli` Inventory & Marketplace Sync Sample

A lightweight, framework-free PHP 8+ and MariaDB/MySQL reference implementation demonstrating patterns used in high-table-count legacy production systems:

- **Strict `mysqli` hygiene:** Parameterized prepared statements (`bind_param`), strict error reporting (`MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT`), and explicit character sets (`utf8mb4`).
- **Concurrency & Data Integrity:** ACID transactions with `SELECT ... FOR UPDATE` row-level locking to prevent overselling during simultaneous marketplace order webhooks (Shopify/Amazon/eBay).
- **Idempotency:** Duplicate webhook protection using unique marketplace order keys.
- **Resilient Cron Processing:** Outbound marketplace stock sync queue with exponential backoff retries.
- **Zero-Dependency Tests:** Self-contained CLI test suite verifying locking, rollback on insufficient stock, and idempotent order ingestion.

## Quick Setup
1. Import `schema.sql` into MariaDB/MySQL.
2. Copy `config/database.php` credentials for your local DB.
3. Run tests: `php tests/run_tests.php`
4. Run worker: `php cron/sync_inventory_queue.php`