<?php

use App\Enums\ErpSyncState;
use App\Enums\OrderOrigin;
use App\Models\Account;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Modules\IdentityAccess\Models\AuditLog;
use App\Modules\IntegrationEngine\Actions\ExportSalesOrdersAction;
use App\Modules\IntegrationEngine\Models\OutboundOrderExportItem;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
});

it('exports eligible portal orders to CSV with checksum, updates counters, and logs audit', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $account = Account::factory()->create(['external_id' => 'ACC-001', 'account_number' => '1001']);
    $product = Product::factory()->create(['sku' => 'SKU-100', 'external_id' => 'PROD-100']);

    $order = SalesOrder::factory()->for($account)->create([
        'origin' => OrderOrigin::PORTAL,
        'erp_sync_state' => ErpSyncState::PENDING,
        'last_exported_at' => null,
        'outbound_export_count' => 0,
    ]);
    $order->lines()->create([
        'product_id' => $product->getKey(),
        'sku' => $product->sku,
        'quantity' => '2.0000',
        'unit_price' => '15.00',
        'total_price' => '30.00',
        'currency' => 'GBP',
        'line_number' => '1',
    ]);

    $export = app(ExportSalesOrdersAction::class)->handle($admin->getKey());

    expect($export->status)->toBe('completed')
        ->and($export->order_count)->toBe(1)
        ->and($export->checksum_sha256)->not->toBeNull()
        ->and($export->file_path)->not->toBeNull();

    Storage::disk('local')->assertExists((string) $export->file_path);

    $csv = Storage::disk('local')->get((string) $export->file_path);
    expect($csv)->toContain($order->order_number)
        ->and($csv)->toContain('SKU-100')
        ->and(hash('sha256', (string) $csv))->toBe($export->checksum_sha256);

    $order->refresh();
    expect($order->last_exported_at)->not->toBeNull()
        ->and($order->outbound_export_count)->toBe(1)
        ->and(OutboundOrderExportItem::query()->where('sales_order_id', $order->getKey())->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'order.exported')->where('subject_id', (string) $export->getKey())->exists())->toBeTrue();
});

it('prevents duplicate export of already-exported orders and handles empty queue cleanly', function (): void {
    $account = Account::factory()->create();
    $product = Product::factory()->create();

    $order = SalesOrder::factory()->for($account)->create([
        'origin' => OrderOrigin::PORTAL,
        'erp_sync_state' => ErpSyncState::PENDING,
        'last_exported_at' => null,
    ]);
    $order->lines()->create([
        'product_id' => $product->getKey(),
        'sku' => $product->sku,
        'quantity' => '1.0000',
        'unit_price' => '10.00',
        'total_price' => '10.00',
        'currency' => 'GBP',
        'line_number' => '1',
    ]);

    $first = app(ExportSalesOrdersAction::class)->handle();
    expect($first->status)->toBe('completed')
        ->and($first->order_count)->toBe(1);

    $second = app(ExportSalesOrdersAction::class)->handle();
    expect($second->status)->toBe('empty')
        ->and($second->order_count)->toBe(0)
        ->and($second->file_path)->toBeNull();
});
