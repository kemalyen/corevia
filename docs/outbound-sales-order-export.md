# Outbound SalesOrder Export

## Overview & Boundaries

`IntegrationEngine` owns the outbound `SalesOrder` batch export lifecycle: selecting eligible portal orders, generating deterministic CSV files, computing SHA-256 checksums, tracking batch/item history, and updating sync counters.

- **Action:** `App\Modules\IntegrationEngine\Actions\ExportSalesOrdersAction`
- **Queued Job:** `App\Modules\IntegrationEngine\Jobs\RunOutboundOrderExportJob` (runs on the `integrations` queue)
- **Artisan Command:** `integrations:export-orders`
- **Management UI:** `/management` → `System` → `Outbound Exports` (`OutboundOrderExportResource`)

---

## Database Schema

- `outbound_order_exports`:
  - `batch_reference` (unique string, e.g. `EXP-20261217123000-ABCDEF`)
  - `format` (`csv`)
  - `status` (`completed`, `empty`, etc., indexed)
  - `disk` (`local`) and `file_path` (`integration/out/{batch_reference}.csv`)
  - `checksum_sha256` (64-char SHA-256 hex digest)
  - `order_count` (integer)
  - `triggered_by_user_id` (nullable FK to `users.id`)
  - `started_at`, `completed_at`, `error_message`
- `outbound_order_export_items`:
  - `outbound_order_export_id` (FK to `outbound_order_exports.id`)
  - `sales_order_id` (FK to `sales_orders.id`)
  - `status` (`exported`), `error_message`
  - Unique constraint on `(outbound_order_export_id, sales_order_id)`
- `sales_orders`:
  - `last_exported_at` (nullable timestamp)
  - `outbound_export_count` (unsigned integer, default `0`)

---

## Eligibility Criteria

An order is included in an outbound export batch only when **all** of the following are true:

1. `origin` = `portal` (`OrderOrigin::PORTAL`) — ERP-imported orders are never re-exported.
2. `erp_sync_state` = `pending` (`ErpSyncState::PENDING`).
3. `last_exported_at` is `NULL` — prevents duplicate exports across repeated or concurrent runs.

---

## Processing Semantics

1. **Concurrency & Idempotency:**
   - `ExportSalesOrdersAction` runs inside `DB::transaction(..., 3)` using `lockForUpdate()` on eligible `SalesOrder` rows so concurrent workers cannot claim the same orders.
2. **Empty Queue Handling:**
   - If no eligible orders exist, an `OutboundOrderExport` record is created with `status = 'empty'` and `order_count = 0`, and no CSV file is written.
3. **Deterministic CSV & Checksum:**
   - Orders are sorted by `sales_orders.id`, and lines by `sales_order_lines.id`.
   - The CSV is written to `storage/app/private/integration/out/{batch_reference}.csv` on the `local` disk, and its SHA-256 checksum is stored in `checksum_sha256`.
4. **Order & Audit Updates:**
   - Each exported order has `last_exported_at` set and `outbound_export_count` incremented.
   - An `order.exported` entry is recorded in `audit_logs` via `RecordAuditLog`.

---

## CSV Contract

UTF-8, comma-delimited, with the following header order:

```text
order_number,order_date,account_external_id,account_number,currency,total_amount,customer_reference,line_number,sku,product_external_id,quantity,unit_price,line_total,unit_of_measure
```

---

## Operations

### Queue Worker
Queued exports run on the `integrations` queue. Ensure a worker is running:

```bash
php artisan queue:work --queue=integrations --timeout=600 --tries=3
```

### Artisan CLI
Dispatch to the `integrations` queue:

```bash
php artisan integrations:export-orders
```

Run synchronously (without a queue worker):

```bash
php artisan integrations:export-orders --sync
```

### Management UI (`/management`)
Users with `view-integration-runs` can view export batches and download generated CSVs. Users with `retry-integration-runs` can trigger **Run Export** from `System → Outbound Exports`.
