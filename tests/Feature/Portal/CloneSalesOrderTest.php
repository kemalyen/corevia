<?php

use App\Enums\AccountProductAccessMode;
use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Livewire\Portal\Orders\Create;
use App\Livewire\Portal\Orders\Show;
use App\Models\Account;
use App\Models\AccountProductPrice;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Modules\IdentityAccess\Models\AuditLog;
use App\Portal\Actions\CloneSalesOrderToDraft;
use App\Portal\Orders\VendorOrderDraft;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('clones a valid account order into the draft and records an audit log', function (): void {
    $account = Account::factory()->create([
        'account_type' => AccountType::VENDOR,
        'account_status' => AccountStatus::ACTIVE,
        'product_access_mode' => AccountProductAccessMode::OPEN,
    ]);
    $user = User::factory()->create(['account_id' => $account->getKey(), 'is_active' => true]);
    $user->assignRole('vendor-user');

    $product = Product::factory()->create(['price' => '25.00', 'currency' => 'GBP', 'unit_of_measure' => 'EA']);
    $order = SalesOrder::factory()->for($account)->create(['currency' => 'GBP']);
    $order->lines()->create([
        'product_id' => $product->getKey(),
        'sku' => $product->sku,
        'description' => $product->name,
        'quantity' => '3.0000',
        'unit_price' => '25.00',
        'total_price' => '75.00',
        'currency' => 'GBP',
        'unit_of_measure' => 'EA',
        'line_number' => '1',
    ]);

    $this->actingAs($user);

    Livewire::test(Show::class, ['salesOrder' => $order])
        ->call('cloneToOrder')
        ->assertRedirect(route('portal.orders.create'));

    $draftLines = app(VendorOrderDraft::class)->current($user);

    expect($draftLines)->toHaveCount(1)
        ->and($draftLines[0]['product_id'])->toBe($product->getKey())
        ->and($draftLines[0]['quantity'])->toBe('3')
        ->and($draftLines[0]['price'])->toBe('25.00')
        ->and(AuditLog::query()->where('event', 'order.cloned')->where('subject_id', (string) $order->getKey())->exists())->toBeTrue();
});

it('rejects cloning an order belonging to another account', function (): void {
    $account = Account::factory()->create([
        'account_type' => AccountType::VENDOR,
        'account_status' => AccountStatus::ACTIVE,
    ]);
    $otherAccount = Account::factory()->create([
        'account_type' => AccountType::VENDOR,
        'account_status' => AccountStatus::ACTIVE,
    ]);

    $user = User::factory()->create(['account_id' => $account->getKey(), 'is_active' => true]);
    $user->assignRole('vendor-user');

    $otherOrder = SalesOrder::factory()->for($otherAccount)->create();

    expect(fn () => app(CloneSalesOrderToDraft::class)->handle($user, $otherOrder))
        ->toThrow(AuthorizationException::class);
});

it('skips restricted products and surfaces repriced items in the draft notice', function (): void {
    $account = Account::factory()->create([
        'account_type' => AccountType::VENDOR,
        'account_status' => AccountStatus::ACTIVE,
        'product_access_mode' => AccountProductAccessMode::RESTRICTED,
    ]);
    $user = User::factory()->create(['account_id' => $account->getKey(), 'is_active' => true]);
    $user->assignRole('vendor-user');

    $permittedProduct = Product::factory()->create(['sku' => 'PERM-01', 'price' => '10.00', 'currency' => 'GBP', 'unit_of_measure' => 'EA']);
    $restrictedProduct = Product::factory()->create(['sku' => 'REST-01', 'price' => '15.00', 'currency' => 'GBP', 'unit_of_measure' => 'EA']);

    $account->permittedProducts()->attach($permittedProduct->getKey());

    AccountProductPrice::query()->create([
        'account_id' => $account->getKey(),
        'product_id' => $permittedProduct->getKey(),
        'amount' => '12.50',
        'currency' => 'GBP',
        'unit_of_measure' => 'EA',
    ]);

    $order = SalesOrder::factory()->for($account)->create(['currency' => 'GBP']);
    $order->lines()->create([
        'product_id' => $permittedProduct->getKey(),
        'sku' => $permittedProduct->sku,
        'description' => $permittedProduct->name,
        'quantity' => '2.0000',
        'unit_price' => '10.00',
        'total_price' => '20.00',
        'currency' => 'GBP',
        'unit_of_measure' => 'EA',
        'line_number' => '1',
    ]);
    $order->lines()->create([
        'product_id' => $restrictedProduct->getKey(),
        'sku' => $restrictedProduct->sku,
        'description' => $restrictedProduct->name,
        'quantity' => '1.0000',
        'unit_price' => '15.00',
        'total_price' => '15.00',
        'currency' => 'GBP',
        'unit_of_measure' => 'EA',
        'line_number' => '2',
    ]);

    $this->actingAs($user);

    Livewire::test(Show::class, ['salesOrder' => $order])
        ->call('cloneToOrder')
        ->assertRedirect(route('portal.orders.create'));

    Livewire::test(Create::class)
        ->assertSee('PERM-01')
        ->assertSee('12.50')
        ->assertSee('REST-01')
        ->assertSee('no longer available');
});
