<?php

namespace App\Policies;

use App\Models\MarketplaceInvoice;
use App\Models\MarketplaceOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class MarketplaceInvoicePolicy
{
    public static function enabled(): bool
    {
        return config('commerce.enabled') === true && config('invoices.enabled') === true;
    }

    public static function writesEnabled(): bool
    {
        return self::enabled() && config('invoices.draft_writes_enabled') === true;
    }

    public function viewAny(User $user): bool
    {
        return self::enabled() && $user->account_status === 'active';
    }

    public function studio(User $user): bool
    {
        return $this->viewAny($user) && $user->isCreator();
    }

    public function create(User $user, MarketplaceOrder $order): bool
    {
        return self::writesEnabled() && $this->studio($user)
            && (int)$order->seller_id === (int)$user->id && (int)$order->buyer_id !== (int)$user->id;
    }

    public function view(User $user, MarketplaceInvoice $invoice): bool
    {
        return $this->viewAny($user) && (
            ($user->isCreator() && (int)$invoice->issuer_id === (int)$user->id)
            || ((int)$invoice->recipient_id === (int)$user->id && in_array($invoice->status,['issued','void'],true))
        );
    }

    public function update(User $user, MarketplaceInvoice $invoice): bool
    {
        return self::writesEnabled() && $this->studio($user) && (int)$invoice->issuer_id === (int)$user->id;
    }

    public function scoped(User $user, bool $studio): Builder
    {
        abort_unless($studio ? $this->studio($user) : $this->viewAny($user),404);
        $query=MarketplaceInvoice::query()->whereHas('order',fn(Builder $q)=>$q
            ->whereColumn('marketplace_orders.seller_id','marketplace_invoices.issuer_id')
            ->whereColumn('marketplace_orders.buyer_id','marketplace_invoices.recipient_id'));
        // New-format documents require the original sealed participants in list,
        // detail and MCP scopes. Legacy non-random documents keep their old scope.
        $hasSnapshots=Schema::hasTable('marketplace_invoice_snapshots');
        $hasReservations=Schema::hasTable('marketplace_invoice_number_reservations');
        $query->where(function (Builder $q) use($hasSnapshots,$hasReservations): void {
            $q->whereIn('status',['draft','discarded'])
                ->orWhere(function (Builder $legacy) use($hasSnapshots,$hasReservations): void {
                    $legacy->whereIn('status',['issued','void'])->whereRaw("LOWER(invoice_number) NOT LIKE 'inv-%'");
                    if ($hasSnapshots) $legacy->whereNotExists(fn($s)=>$s->selectRaw('1')->from('marketplace_invoice_snapshots')
                        ->whereColumn('marketplace_invoice_id','marketplace_invoices.id'));
                    if ($hasReservations) $legacy->whereNotExists(fn($s)=>$s->selectRaw('1')->from('marketplace_invoice_number_reservations')
                        ->whereColumn('marketplace_invoice_id','marketplace_invoices.id'));
                });
            if ($hasSnapshots && $hasReservations) $q->orWhere(function (Builder $sealed): void {
                $sealed->whereIn('status',['issued','void'])->whereExists(fn($s)=>$s->selectRaw('1')->from('marketplace_invoice_snapshots')
                    ->whereColumn('marketplace_invoice_id','marketplace_invoices.id')
                    ->whereColumn('issuer_id','marketplace_invoices.issuer_id')
                    ->whereColumn('recipient_id','marketplace_invoices.recipient_id'))
                    ->whereExists(fn($s)=>$s->selectRaw('1')->from('marketplace_invoice_number_reservations')
                        ->whereColumn('marketplace_invoice_id','marketplace_invoices.id')
                        ->whereColumn('invoice_number','marketplace_invoices.invoice_number'));
            });
        });
        return $studio ? $query->where('issuer_id',$user->id)
            : $query->where('recipient_id',$user->id)->whereIn('status',['issued','void']);
    }
}
