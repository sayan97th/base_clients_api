<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;


class Invoice extends Model
{
    use HasUuids;

    public const STATUSES        = ['unpaid', 'paid', 'overdue', 'refund', 'partial_refund', 'dispute', 'void'];
    public const CURRENCY_TYPES  = ['usd', 'credits'];
    public const PAYMENT_METHODS = ['Account Balance', 'Credit Card'];

    protected $fillable = [
        'unique_id',
        'invoice_number',
        'user_id',
        'order_id',
        'session_id',
        'session_title',
        'details_deferred',
        'status',
        'payment_method',
        'payment_intent_id',
        'currency_type',
        'subtotal_amount',
        'discount_amount',
        'discount_type',
        'total_amount',
        'credit_amount',
        'refund_amount',
        'notes',
        'share_key',
        'sharing_enabled',
        'date_issued',
        'date_due',
        'date_paid',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_amount'  => 'float',
            'discount_amount'  => 'float',
            'total_amount'     => 'float',
            'credit_amount'    => 'float',
            'refund_amount'    => 'float',
            'sharing_enabled'  => 'boolean',
            'details_deferred' => 'boolean',
            'date_issued'      => 'datetime',
            'date_due'         => 'datetime',
            'date_paid'        => 'datetime',
            'refunded_at'      => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // An SEO subscription period is settled as soon as its invoice is
        // paid, whichever way it was paid (payment link, client portal, an
        // admin marking it paid), so the schedule moves on right away.
        static::updated(function (Invoice $invoice) {
            if (! $invoice->wasChanged('status') || $invoice->status !== 'paid') {
                return;
            }

            DB::afterCommit(function () use ($invoice) {
                try {
                    app(\App\Services\SeoSubscriptionBillingService::class)->handleInvoicePaid($invoice);
                } catch (\Throwable $e) {
                    logger()->warning("Failed to settle the SEO subscription period of invoice {$invoice->id}", [
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        });
    }

    /**
     * Whether this invoice was settled using the customer's account credits.
     *
     * The credits checkout flow is the only path that sets currency_type to
     * "credits" (see CartController), so it is the single reliable signal — the
     * "Account Balance" payment_method alone is not, since manually created USD
     * invoices also default to it.
     *
     * Coupons and discounts can never be applied to credit payments, so this is
     * the single source of truth used across the admin responses to decide
     * whether discount / coupon data should be suppressed.
     */
    public function isPaidWithCredits(): bool
    {
        return $this->currency_type === 'credits';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LinkBuildingOrder::class, 'order_id');
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(InvoiceLineItem::class);
    }

    public function billedTo(): HasOne
    {
        return $this->hasOne(InvoiceBilledTo::class);
    }

    public function couponDiscounts(): HasMany
    {
        return $this->hasMany(InvoiceCouponDiscount::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(InvoiceHistory::class);
    }
}
