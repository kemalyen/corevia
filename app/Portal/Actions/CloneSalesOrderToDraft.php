<?php

namespace App\Portal\Actions;

use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Modules\IdentityAccess\Actions\RecordAuditLog;
use App\Portal\Catalogue\AccountProductVisibility;
use App\Portal\Orders\NormalizeOrderQuantity;
use App\Portal\Orders\VendorOrderDraft;
use App\Portal\Pricing\ResolveAccountProductPrice;
use App\Portal\VendorAccountContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class CloneSalesOrderToDraft
{
    public function __construct(
        private VendorAccountContext $accountContext,
        private AccountProductVisibility $visibility,
        private ResolveAccountProductPrice $priceResolver,
        private NormalizeOrderQuantity $normalizeQuantity,
        private VendorOrderDraft $draft,
        private RecordAuditLog $auditLog,
    ) {}

    /**
     * @return array{
     *     added: list<array<string, mixed>>,
     *     skipped: list<array{sku: string, name: string, reason: string}>,
     *     repriced: list<array{sku: string, name: string, old_price: string, new_price: string, currency: string}>
     * }
     *
     * @throws AuthorizationException
     */
    public function handle(User $user, SalesOrder $salesOrder): array
    {
        $account = $this->accountContext->resolve($user);

        if ($salesOrder->account_id !== $account->getKey() || ! Gate::forUser($user)->allows('view', $salesOrder)) {
            throw new AuthorizationException('You are not authorised to clone this order.');
        }

        $salesOrder->loadMissing('lines.product');

        $visibleProductIds = $this->visibility->query($account)
            ->whereKey($salesOrder->lines->pluck('product_id')->filter()->all())
            ->pluck('id')
            ->all();
        $visibleLookup = array_flip($visibleProductIds);

        $added = [];
        $skipped = [];
        $repriced = [];
        $draftLines = [];

        foreach ($salesOrder->lines as $line) {
            $product = $line->product;
            $sku = $product?->sku ?? (string) $line->sku;
            $name = $product?->name ?? (string) ($line->description ?? $sku);

            if (! $product instanceof Product || ! isset($visibleLookup[$product->getKey()])) {
                $skipped[] = [
                    'sku' => $sku,
                    'name' => $name,
                    'reason' => 'Product is no longer available in your catalogue.',
                ];

                continue;
            }

            $effectivePrice = $this->priceResolver->resolve($account, $product);

            if ($effectivePrice === null) {
                $skipped[] = [
                    'sku' => $sku,
                    'name' => $name,
                    'reason' => 'Pricing is currently unavailable for this product.',
                ];

                continue;
            }

            $normalizedQuantity = $this->normalizeQuantity->handle($line->quantity);
            $newUnitPrice = (string) BigDecimal::of($effectivePrice->amount)->toScale(2, RoundingMode::HalfUp);
            $oldUnitPrice = (string) BigDecimal::of((string) $line->unit_price)->toScale(2, RoundingMode::HalfUp);

            if ($newUnitPrice !== $oldUnitPrice) {
                $repriced[] = [
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'old_price' => $oldUnitPrice,
                    'new_price' => $newUnitPrice,
                    'currency' => $effectivePrice->currency,
                ];
            }

            $draftLine = [
                'product_id' => $product->getKey(),
                'sku' => $product->sku,
                'name' => $product->name,
                'price' => $effectivePrice->amount,
                'currency' => $effectivePrice->currency,
                'unit_of_measure' => $effectivePrice->unitOfMeasure,
                'price_source' => $effectivePrice->source->value,
                'quantity' => $normalizedQuantity,
                'total' => (string) BigDecimal::of($effectivePrice->amount)
                    ->multipliedBy($normalizedQuantity)
                    ->toScale(2, RoundingMode::HalfUp),
            ];

            $draftLines[] = $draftLine;
            $added[] = $draftLine;
        }

        $this->draft->replace($user, $draftLines);

        $this->auditLog->handle(
            event: 'order.cloned',
            actorId: $user->getKey(),
            actorType: 'user',
            accountId: $account->getKey(),
            subject: $salesOrder,
            metadata: [
                'source_order_id' => $salesOrder->getKey(),
                'source_order_number' => $salesOrder->order_number,
                'added_count' => count($added),
                'skipped_count' => count($skipped),
                'repriced_count' => count($repriced),
            ],
        );

        return [
            'added' => $added,
            'skipped' => $skipped,
            'repriced' => $repriced,
        ];
    }
}
