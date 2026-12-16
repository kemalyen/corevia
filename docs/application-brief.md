# Corevia AI — Application Brief

## 1. Product Overview
Corevia AI is a modular-monolith B2B account management, order portal, and ERP-integration platform built with **Laravel 13**, **Filament v5** (`/management`), and **Livewire 4** (`/portal`).

It serves two distinct user groups:
- **Internal Staff (`/management`):** Super-admins, master-data managers, account managers, and order managers.
- **External Vendor Users (`/portal`):** Account-linked buyers/vendors who browse their permitted catalogue, place orders, export reports, and use an AI assistant.

---

## 2. Core Capabilities Currently Built

### A. Identity & Access Management (`Spatie Permission` + Policies)
- **5 Roles:** `super-admin`, `master-data`, `account-manager`, `order-manager`, `vendor-user`.
- **Granular Permissions:** Controlling panel access, account/product/category/order CRUD, catalogue management, and integration run visibility/retries.
- **Account Assignment:** `account-manager` users are linked to specific accounts via `account_manager_to_account` and scoped by policies (`AccountPolicy`, `SalesOrderPolicy`).
- **Portal Guard:** `EnsureVendorPortalAccess` middleware and `VendorAccountContext` ensure only active `vendor-user` accounts with an active `Vendor` account can access `/portal`.

### B. DataHub (Core Domain Models & Actions)
- **Entities:** `Account`, `Product`, `ProductCategory`, `AccountProductPrice`, `SalesOrder`, `SalesOrderLine`, `User`.
- **ERP Decoupling:** `external_id` on core entities, `OrderOrigin` (portal vs. imported), and `ErpSyncState` on orders.
- **Write Actions (`app/Modules/DataHub/Actions/`):**
  - `UpsertAccount`, `UpsertProduct`, `UpsertAccountProductPrice`, `MapProductCategory`, `UpsertSalesOrder` (transactional order + line upserts).

### C. IntegrationEngine (CSV Ingestion Pipeline)
- **Automated Discovery & Queueing:** Scheduled every minute (`routes/console.php`) with single-server locks; processes on the `integrations` queue.
- **5 Supported CSV Datasets:** `accounts-`, `products-`, `account-product-prices-`, `product-category-mappings-`, `sales-orders-`.
- **Reliability:** Streaming CSV reader (`CsvStreamReader`, up to 50 MB / 100k rows), SHA-256 deduplication, relational staging (`staged_sales_order_rows`) for multi-line orders, error logging (`ingestion_errors`), and automatic archiving/quarantine (`in/`, `processing/`, `archive/`, `failed/`).

### D. Management Panel (`/management` — Filament v5)
- **Resources:**
  - `AccountResource`: View, Edit, **Catalogue Access** (`ManageAccountCatalogue`), Users (`ManageAccountUsers`), Sales Orders (`ManageAccountSalesOrders`), Product Prices (`ManageAccountProductPrices`).
  - `ProductResource` & `ProductCategoryResource`.
  - `SalesOrderResource` (with `SalesorderLinesRelationManager`).
  - `IngestionResource` (with `ErrorsRelationManager`).
  - `UserResource`.
- **Dashboard Widgets:** `DailyOrdersChart`, `RecentIngestionsTable`, `RecentlyUpdatedProductsTable`.

### E. Vendor Portal (`/portal` — Livewire 4)
- **Pages:** `Dashboard`, `Products` (catalogue search), `Orders` (`Index`, `Create`, `Show`), `Reports` (with CSV export via `OrderReportController`), `Profile`, and `Assistant`.
- **Catalogue & Pricing Engine (`app/Portal/`):**
  - `AccountProductVisibility`: Supports `open`, `restricted`, and grant-based access (`permittedProducts` + `permittedProductCategories` with hierarchy).
  - `ResolveAccountProductPrice`: Resolves effective account-specific pricing overrides vs. base product price.
  - `VendorOrderDraft` & `SubmitVendorOrder`: Draft management and atomic order submission.

### F. AI Orchestrator (`app/Portal/Assistant/`)
- **Decoupled Design:** Uses `laravel/ai` via `AiProvider` interface (`LaravelAiProvider`); AI has **no direct database access**.
- **9 Deterministic Tools (`VendorAssistantToolRegistry`):** `search_products`, `get_product`, `get_stock`, `list_orders`, `get_order`, `get_order_draft`, `add_order_draft_line`, `update_order_draft_line`, `remove_order_draft_line`.
- **Safety Guardrails:** Strictly scoped to the active vendor account; cannot submit orders directly (user must review and confirm in the UI). Conversations and messages are persisted in `assistant_conversations` and `assistant_messages`.

---

## 3. Areas Ready for New Features
1. **QueryEngine & BI:** Dedicated analytics/reporting module, cross-account KPIs, or management-side dashboards.
2. **Internal AI Assistant:** An AI assistant in `/management` for account managers (order trends, anomaly detection, account summaries).
3. **Outbound ERP Sync:** Exporting portal-submitted `SalesOrder` records back to ERP-ready CSVs or APIs.
4. **Live ERP Connectors:** SAP / Oracle adapters in `IntegrationEngine` alongside the existing CSV pipeline.
5. **Portal Enhancements:** Stock/inventory visibility, order approval workflows, or self-service account features.
