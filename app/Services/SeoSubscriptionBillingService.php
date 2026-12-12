<?php

namespace App\Services;

use App\Jobs\SendAdminSeoSubscriptionBillingNotificationJob;
use App\Jobs\SendAdminSeoSubscriptionPaymentMethodAlertJob;
use App\Jobs\SendEmailJob;
use App\Mail\AdminSeoSubscriptionBillingNotification;
use App\Mail\SeoSubscriptionBillingEmail;
use App\Mail\SeoSubscriptionPaymentLinkEmail;
use App\Models\Invoice;
use App\Models\InvoiceHistory;
use App\Models\PaymentProfile;
use App\Models\SeoPackage;
use App\Models\SeoPackageSubscription;
use App\Models\SeoSubscriptionCharge;
use App\Models\Transaction;
use App\Models\User;
use App\Support\BillingCalendar;
use App\Support\FrontendUrl;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Recurring billing for admin managed SEO subscriptions.
 *
 * How a renewal works:
 *   1. Each billing period gets exactly one SeoSubscriptionCharge row
 *      (unique per subscription and period start), and a calendar month
 *      that already has a paid period is never charged again, even when the
 *      schedule was moved by hand. A month paid outside the portal can be
 *      recorded as paid so the renewal skips it.
 *   2. The period gets a regular portal invoice, "December - SEO Services",
 *      the same kind of invoice the team used to duplicate by hand. The
 *      client can always see and pay it from their portal.
 *   3. The client's card on file is charged off-session through Stripe with
 *      an idempotency key, reusing the invoice card payment flow (authorize,
 *      record, then capture).
 *   4. A declined renewal is retried on a dunning schedule. Declines that a
 *      retry cannot fix (expired card, authentication required, no card on
 *      file) are not retried, so the client's card is not hit pointlessly.
 *
 * Payment links: a subscription can be collected by invoice payment link
 * instead of the card on file (renewal_method). On the billing date the
 * client is emailed the period invoice with a secure link, pays it with any
 * card without logging in, and the period is marked paid as soon as the
 * invoice is paid. "card_or_payment_link" charges the card when there is a
 * valid one and only sends the link when there is not, or when the card was
 * declined and no more retries are left.
 *
 * An admin can also send a payment link at any time for up to
 * MAX_PAYMENT_LINK_MONTHS upcoming months, so a client can pay ahead. All the
 * months go on one invoice (one line per month) and every period on it is
 * marked paid when that invoice is paid. Charging one of those months by card
 * or recording it as paid outside the portal voids the shared invoice, and
 * the other months are billed again on their own dates.
 *
 * When client emails are enabled (client_emails_enabled), the client gets a
 * payment confirmation, a payment failed notice (first and final failure
 * only) and an optional reminder a few days before each renewal. With client
 * emails off, the subscription is quiet: only payment link emails, which are
 * how the client pays, are ever sent. The admin recipients in Email Notification Settings get their own
 * email for every collected payment and every failed renewal, plus an in-app
 * notification when a renewal fails.
 *
 * Saved cards matter too: when a client removes the last valid card an auto
 * renewal depends on, both the client and the admins are told before the
 * renewal fails, and adding a new card retries a declined renewal on the
 * next billing run. How far behind a subscription is (payment pending,
 * months owed) is derived by SeoSubscriptionPaymentHealthService.
 */
class SeoSubscriptionBillingService
{
    /** Most upcoming months one payment link can bill, so a client can pay ahead. */
    public const MAX_PAYMENT_LINK_MONTHS = 3;

    /** Days to wait before each automatic retry of a declined renewal. */
    public const RETRY_SCHEDULE_DAYS = [3, 5, 7];

    /** Declines a retry cannot fix, the client has to act first. */
    public const NON_RETRYABLE_ERROR_CODES = [
        'authentication_required',
        'expired_card',
        'lost_card',
        'stolen_card',
        'pickup_card',
        'fraudulent',
        'incorrect_number',
        'invalid_account',
        'card_not_supported',
        'restricted_card',
        'no_payment_method',
        'invalid_payment_method',
        'card_owner_mismatch',
        'invoice_not_payable',
        'client_missing',
    ];

    public function __construct(
        protected InvoiceCardPaymentService $card_payment_service,
        protected InvoiceNumberGenerator $invoice_number_generator,
        protected NotificationService $notification_service,
        protected SeoSubscriptionPaymentHealthService $health_service,
    ) {}

    // ── Activation and settings ─────────────────────────────────────────────

    /**
     * Creates a subscription from validated admin input. The billing anchor
     * is the first billing date's day of the month.
     */
    public function activate(array $data): SeoPackageSubscription
    {
        $package      = isset($data['package_id']) ? SeoPackage::find($data['package_id']) : null;
        $pricing_type = $data['pricing_type'] ?? SeoPackageSubscription::PRICING_PACKAGE;

        $monthly_price = $pricing_type === SeoPackageSubscription::PRICING_CUSTOM
            ? round((float) $data['custom_price'], 2)
            : (float) ($package?->price_per_month ?? 0);

        $starts_at         = Carbon::parse($data['starts_at'])->startOfDay();
        $next_billing_date = isset($data['first_billing_date'])
            ? Carbon::parse($data['first_billing_date'])->startOfDay()
            : $starts_at->copy();

        return DB::transaction(fn () => SeoPackageSubscription::create([
            'user_id'                  => $data['user_id'],
            'seo_package_id'           => $package?->id,
            'plan_name'                => $this->resolvePlanName($data, $package),
            'pricing_type'             => $pricing_type,
            'monthly_price'            => $monthly_price,
            'invoice_item_label'       => $this->nullIfBlank($data['invoice_item_label'] ?? null),
            'invoice_item_description' => $this->nullIfBlank($data['invoice_item_description'] ?? null),
            'auto_renew'               => (bool) ($data['auto_renew'] ?? false),
            'renewal_method'           => $data['renewal_method'] ?? SeoPackageSubscription::RENEWAL_METHOD_CARD,
            'client_emails_enabled'    => (bool) ($data['client_emails_enabled'] ?? true),
            'payment_profile_id'       => $data['payment_profile_id'] ?? null,
            'billing_anchor_day'       => $next_billing_date->day,
            'next_billing_date'        => $next_billing_date->toDateString(),
            'reminder_days_before'     => array_key_exists('reminder_days_before', $data) ? $data['reminder_days_before'] : SeoPackageSubscription::DEFAULT_REMINDER_DAYS,
            'payment_status'           => SeoPackageSubscription::PAYMENT_STATUS_CURRENT,
            'status'                   => 'active',
            'starts_at'                => $starts_at->toDateString(),
            'ends_at'                  => $data['ends_at'] ?? null,
            'notes'                    => $data['notes'] ?? null,
        ]));
    }

    /**
     * Applies a partial update from the admin. Changing the price only
     * affects future periods; invoices already issued keep their amount.
     */
    public function updateSettings(SeoPackageSubscription $subscription, array $data): SeoPackageSubscription
    {
        $updates = [];

        if (array_key_exists('pricing_type', $data) || array_key_exists('package_id', $data) || array_key_exists('custom_price', $data)) {
            $pricing_type = $data['pricing_type'] ?? $subscription->pricing_type;
            $package_id   = array_key_exists('package_id', $data) ? $data['package_id'] : $subscription->seo_package_id;
            $package      = $package_id ? SeoPackage::find($package_id) : null;

            $updates['pricing_type']   = $pricing_type;
            $updates['seo_package_id'] = $package?->id;
            $updates['monthly_price']  = $pricing_type === SeoPackageSubscription::PRICING_CUSTOM
                ? round((float) ($data['custom_price'] ?? $subscription->monthly_price), 2)
                : (float) ($package?->price_per_month ?? $subscription->monthly_price);
            $updates['plan_name'] = $this->resolvePlanName(
                ['custom_plan_name' => $data['custom_plan_name'] ?? ($pricing_type === SeoPackageSubscription::PRICING_CUSTOM ? $subscription->plan_name : null)],
                $package
            );
        } elseif (array_key_exists('custom_plan_name', $data) && $subscription->isCustomPricing()) {
            $updates['plan_name'] = $this->resolvePlanName($data, $subscription->package);
        }

        foreach (['invoice_item_label', 'invoice_item_description', 'notes'] as $text_field) {
            if (array_key_exists($text_field, $data)) {
                $updates[$text_field] = $this->nullIfBlank($data[$text_field]);
            }
        }

        foreach (['payment_profile_id', 'reminder_days_before', 'ends_at', 'renewal_method'] as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = $data[$field];
            }
        }

        if (array_key_exists('next_billing_date', $data) && $data['next_billing_date']) {
            $next_billing_date = Carbon::parse($data['next_billing_date'])->startOfDay();

            $updates['next_billing_date']      = $next_billing_date->toDateString();
            $updates['billing_anchor_day']     = $next_billing_date->day;
            $updates['last_reminder_sent_for'] = null;
        }

        if (array_key_exists('client_emails_enabled', $data)) {
            $updates['client_emails_enabled'] = (bool) $data['client_emails_enabled'];
        }

        if (array_key_exists('auto_renew', $data)) {
            $auto_renew = (bool) $data['auto_renew'];

            $updates['auto_renew']             = $auto_renew;
            $updates['auto_renew_disabled_at'] = $auto_renew ? null : ($subscription->auto_renew ? now() : $subscription->auto_renew_disabled_at);
        }

        $subscription->update($updates);

        return $subscription->refresh();
    }

    /**
     * Ends the subscription at any time, including while payments are
     * pending or several months behind. Unpaid invoices are kept open by
     * default so the balance can still be collected; the admin can void
     * them instead when the debt is written off.
     */
    public function cancel(
        SeoPackageSubscription $subscription,
        ?string $notes = null,
        bool $void_open_invoices = false,
        ?User $admin = null,
    ): SeoPackageSubscription {
        $updates = [
            'status'                 => 'cancelled',
            'cancelled_at'           => now(),
            'auto_renew'             => false,
            'auto_renew_disabled_at' => $subscription->auto_renew ? now() : $subscription->auto_renew_disabled_at,
        ];

        if ($notes !== null && trim($notes) !== '') {
            $updates['notes'] = $notes;
        }

        DB::transaction(function () use ($subscription, $updates, $void_open_invoices, $admin) {
            $subscription->update($updates);

            // Stop pending retries so a cancelled client is never charged again.
            $subscription->charges()
                ->where('status', SeoSubscriptionCharge::STATUS_FAILED)
                ->whereNotNull('next_retry_at')
                ->update(['next_retry_at' => null]);

            if ($void_open_invoices) {
                $this->voidOpenInvoices($subscription, $admin);
            }
        });

        return $subscription->refresh();
    }

    /**
     * Unpaid invoices of periods that were never collected.
     */
    public function openInvoices(SeoPackageSubscription $subscription): \Illuminate\Support\Collection
    {
        $invoice_ids = $subscription->charges()
            ->where('status', '!=', SeoSubscriptionCharge::STATUS_SUCCEEDED)
            ->whereNotNull('invoice_id')
            ->pluck('invoice_id');

        return Invoice::whereIn('id', $invoice_ids)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->get();
    }

    /**
     * Every invoice issued for this subscription, newest period first, for
     * the admin subscription page. An invoice that bills several months
     * ahead is listed once, with the months it covers.
     */
    public function subscriptionInvoices(SeoPackageSubscription $subscription): array
    {
        $charges = $subscription->charges()
            ->whereNotNull('invoice_id')
            ->get(['id', 'invoice_id', 'period_start', 'status', 'paid_at']);

        if ($charges->isEmpty()) {
            return [];
        }

        return Invoice::whereIn('id', $charges->pluck('invoice_id')->unique()->values())
            ->get(['id', 'unique_id', 'invoice_number', 'status', 'total_amount', 'payment_method', 'date_issued', 'date_paid'])
            ->map(function (Invoice $invoice) use ($charges) {
                $covered = $charges->where('invoice_id', $invoice->id)->sortBy(fn ($charge) => $charge->period_start->timestamp)->values();
                $paid_at = $invoice->date_paid ?? $covered->pluck('paid_at')->filter()->first();

                return [
                    'id'             => $invoice->id,
                    'unique_id'      => $invoice->unique_id,
                    'invoice_number' => (string) $invoice->invoice_number,
                    'status'         => $invoice->status,
                    'total_amount'   => (float) $invoice->total_amount,
                    'payment_method' => $invoice->payment_method,
                    'issued_at'      => $invoice->date_issued ? Carbon::parse($invoice->date_issued)->toIso8601String() : null,
                    'paid_at'        => $paid_at ? Carbon::parse($paid_at)->toIso8601String() : null,
                    'period_start'   => $covered->first()?->period_start?->toDateString(),
                    'period_label'   => $this->periodsLabel($covered),
                    'months'         => $covered->count(),
                ];
            })
            ->sortByDesc('period_start')
            ->values()
            ->all();
    }

    // ── Client payment methods ──────────────────────────────────────────────

    /**
     * Called after a client removes a saved card. When no valid card is
     * left and an auto renewing subscription depends on it, the client is
     * asked to add a new card and the admins are told right away, instead
     * of everyone finding out when the renewal fails.
     *
     * Returns the number of subscriptions affected.
     */
    public function handlePaymentMethodRemoved(User $user): int
    {
        $this->health_service->forgetCardStatus($user->id);

        if ($this->health_service->hasUsableCard($user->id)) {
            return 0;
        }

        $subscriptions = SeoPackageSubscription::query()
            ->with(['user', 'package'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('auto_renew', true)
            // A payment link is sent instead when there is no card.
            ->where('renewal_method', SeoPackageSubscription::RENEWAL_METHOD_CARD)
            ->get();

        foreach ($subscriptions as $subscription) {
            $this->sendClientEmail($subscription, SeoSubscriptionBillingEmail::VARIANT_PAYMENT_METHOD_MISSING);
            $this->notifyAdminsOfMissingPaymentMethod($subscription);
        }

        return $subscriptions->count();
    }

    /**
     * Called after a client saves a new card. A declined renewal is retried
     * on the next billing run instead of waiting for the next retry date, or
     * forever when retries had stopped because there was no usable card.
     *
     * Returns the number of charges scheduled for a retry.
     */
    public function handlePaymentMethodAdded(User $user): int
    {
        $this->health_service->forgetCardStatus($user->id);

        $scheduled = 0;

        SeoPackageSubscription::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('auto_renew', true)
            ->where('payment_status', SeoPackageSubscription::PAYMENT_STATUS_PAST_DUE)
            ->whereNotNull('next_billing_date')
            ->get()
            ->each(function (SeoPackageSubscription $subscription) use (&$scheduled) {
                $charge = $subscription->charges()
                    ->whereDate('period_start', $subscription->next_billing_date->toDateString())
                    ->where('status', SeoSubscriptionCharge::STATUS_FAILED)
                    ->first();

                if (! $charge) {
                    return;
                }

                $charge->update(['next_retry_at' => now()]);
                $scheduled++;
            });

        return $scheduled;
    }

    // ── Charging ────────────────────────────────────────────────────────────

    /**
     * Bills the subscription's current period (the one starting on
     * next_billing_date). Used by the scheduler for renewals and by admins
     * for "Charge now".
     *
     * Returns ['success' => bool, 'message' => string, 'status_code' => int,
     *          'charge' => ?SeoSubscriptionCharge]
     */
    public function chargeCurrentPeriod(
        SeoPackageSubscription $subscription,
        string $trigger,
        ?User $admin = null,
        ?PaymentProfile $payment_profile_override = null,
    ): array {
        $lock = Cache::lock("seo-subscription-billing:{$subscription->id}", 120);

        if (! $lock->get()) {
            return $this->result(false, 'A charge for this subscription is already in progress.', 409);
        }

        try {
            $subscription->refresh();

            if (! $subscription->isActive()) {
                return $this->result(false, 'Only active subscriptions can be charged.', 422);
            }

            if ($subscription->monthly_price < 0.5) {
                return $this->result(false, 'The monthly price is below the minimum card charge of $0.50.', 422);
            }

            $period_start = $this->ensureNextBillingDate($subscription);

            if ($subscription->ends_at && $period_start->gt($subscription->ends_at)) {
                return $this->result(false, 'This subscription ends before the next billing period, so there is nothing left to charge.', 422);
            }

            // Never more than one payment per calendar month: another period
            // of this month was already paid (for example the schedule was
            // moved after a payment), so skip ahead instead of charging.
            $paid_this_month = $this->findPaidChargeForMonth($subscription, $period_start);

            if ($paid_this_month && ! $paid_this_month->period_start->isSameDay($period_start)) {
                $next_date = $this->skipPaidMonths($subscription);

                return $this->result(
                    false,
                    "{$paid_this_month->periodLabel()} is already paid, so the client was not charged again. The next charge is on {$next_date->format('M j, Y')}.",
                    409,
                    $paid_this_month,
                );
            }

            // One row per period (unique index): reused by every retry.
            $charge = $this->periodCharge($subscription, $period_start, $trigger);

            if ($charge->isSucceeded()) {
                // Defensive: the period was paid but the schedule did not move.
                $this->advanceBillingDate($subscription, $charge);

                return $this->result(false, "The {$charge->periodLabel()} period has already been paid.", 409, $charge);
            }

            // The month is on a payment link that bills several months ahead.
            if ($this->isOnSharedOpenInvoice($charge)) {
                if ($trigger === SeoSubscriptionCharge::TRIGGER_AUTOMATIC) {
                    return $this->result(false, "{$charge->periodLabel()} is on a payment link for several months that is waiting for the client.", 409, $charge);
                }

                // The admin chose to charge this month by card instead.
                $actor_name = $admin ? ($admin->full_name ?: $admin->email) : 'System';
                $this->releaseInvoice(
                    $charge->invoice_id,
                    $admin,
                    "Invoice voided because {$charge->periodLabel()} was charged to a card by {$actor_name}. The other months are billed again on their own dates.",
                );
                $charge->refresh();
            }

            $invoice = $this->resolvePeriodInvoice($subscription, $charge, $admin);

            // Paid some other way (portal, share link, marked paid by an admin).
            if ($invoice->status === 'paid') {
                $this->markChargePaidExternally($subscription, $charge, $invoice);

                return $this->result(true, "The {$charge->periodLabel()} invoice was already paid, no card was charged.", 200, $charge->refresh());
            }

            $payment_profile = $payment_profile_override ?? $this->resolvePaymentProfile($subscription);

            // Collected by payment link: always, or when there is no valid card.
            if ($trigger === SeoSubscriptionCharge::TRIGGER_AUTOMATIC && $this->shouldCollectByPaymentLink($subscription, $payment_profile)) {
                return $this->deliverPaymentLink($subscription, $charge, $invoice, $trigger, null, true);
            }

            $charge->attempt_count   = $charge->attempt_count + 1;
            $charge->last_attempt_at = now();
            $charge->trigger         = $trigger;
            $charge->charged_by_id   = $admin?->id;

            if (! $payment_profile) {
                return $this->handleFailure($subscription, $charge, $invoice, [
                    'error_code' => 'no_payment_method',
                    'message'    => 'The client has no card on file. Ask them to add a card or pay the invoice from their portal.',
                ], $trigger);
            }

            $charge->payment_profile_id = $payment_profile->id;
            $charge->card_label         = $this->card_payment_service->formatCardLabel($payment_profile);
            $charge->save();

            $card_label  = $charge->card_label;
            $period_text = $charge->periodLabel();
            $actor_name  = $admin ? ($admin->full_name ?? $admin->email) : 'System';

            $charge_result = $this->card_payment_service->chargeInvoiceOffSession(
                invoice: $invoice,
                payment_profile: $payment_profile,
                payment_source: $trigger === SeoSubscriptionCharge::TRIGGER_AUTOMATIC ? 'seo_subscription_renewal' : 'seo_subscription_manual',
                history: fn (string $payment_intent_id) => [
                    'event'          => 'invoice_paid',
                    'description'    => ($trigger === SeoSubscriptionCharge::TRIGGER_AUTOMATIC
                        ? "SEO subscription auto renewal for {$period_text}. Card on file ({$card_label}) charged."
                        : "SEO subscription payment for {$period_text} charged by admin on card on file ({$card_label}).")
                        . " PaymentIntent: {$payment_intent_id}",
                    'actor_id'       => $admin?->id,
                    'actor_name'     => $actor_name,
                    'actor_initials' => $this->buildInitials($actor_name),
                    'actor_type'     => $admin ? 'admin' : 'system',
                ],
                transaction_description: "SEO subscription {$period_text}, invoice {$invoice->invoice_number} paid with card on file ({$card_label}).",
                extra_metadata: [
                    'seo_subscription_id'  => (string) $subscription->id,
                    'seo_subscription_charge_id' => (string) $charge->id,
                    'billing_period'       => $charge->period_start->toDateString(),
                    'charged_by_admin_id'  => $admin ? (string) $admin->id : '',
                    'charge_trigger'       => $trigger,
                ],
                send_client_receipt: false,
                send_admin_paid_email: false,
                idempotency_key: "seo-subscription-charge-{$charge->id}-attempt-{$charge->attempt_count}",
                stripe_description: "SEO subscription, {$period_text} ({$subscription->displayPlanName()})",
            );

            if (! $charge_result['success']) {
                if (($charge_result['error_code'] ?? null) === 'invoice_not_payable' && $invoice->fresh()?->status === 'paid') {
                    $this->markChargePaidExternally($subscription, $charge, $invoice->fresh());

                    return $this->result(true, "The {$period_text} invoice was already paid, no card was charged.", 200, $charge->refresh());
                }

                // The card was actually tried and declined by Stripe: keep a
                // record of the attempt next to the successful payments.
                if (($charge_result['status_code'] ?? null) === 402) {
                    $this->recordFailedTransaction($subscription, $charge, $invoice, $charge_result, $trigger);
                }

                return $this->handleFailure($subscription, $charge, $invoice, $charge_result, $trigger);
            }

            $charge->fill([
                'status'            => SeoSubscriptionCharge::STATUS_SUCCEEDED,
                'payment_intent_id' => $charge_result['payment_intent_id'] ?? null,
                'paid_at'           => now(),
                'next_retry_at'     => null,
                'failure_code'      => null,
                'failure_message'   => null,
            ])->save();

            $this->advanceBillingDate($subscription, $charge);
            $this->sendClientEmail($subscription->refresh(), SeoSubscriptionBillingEmail::VARIANT_PAYMENT_SUCCEEDED, $charge, $invoice->fresh());
            $this->notifyAdminsByEmail($charge, AdminSeoSubscriptionBillingNotification::VARIANT_PAYMENT_SUCCEEDED);

            return $this->result(true, "Charged \${$this->money($charge->amount)} for {$period_text}.", 200, $charge->refresh());
        } finally {
            $lock->release();
        }
    }

    /**
     * Renewals the scheduler should attempt now: active, auto renew on, the
     * billing date has arrived, and the period is not waiting for a retry.
     */
    public function processDueRenewals(): array
    {
        $summary = ['attempted' => 0, 'succeeded' => 0, 'failed' => 0, 'skipped' => 0, 'links_sent' => 0];
        $today   = BillingCalendar::todayString();

        SeoPackageSubscription::query()
            ->where('status', 'active')
            ->where('auto_renew', true)
            ->whereNotNull('next_billing_date')
            ->whereDate('next_billing_date', '<=', $today)
            ->lazyById(100)
            ->each(function (SeoPackageSubscription $subscription) use (&$summary) {
                if ($subscription->ends_at && $subscription->next_billing_date->gt($subscription->ends_at)) {
                    $summary['skipped']++;
                    return;
                }

                $charge = $subscription->charges()
                    ->whereDate('period_start', $subscription->next_billing_date->toDateString())
                    ->first();

                // The payment link was already sent: wait for the client to pay.
                if ($charge && $charge->isAwaitingPayment()) {
                    $summary[$this->syncExternalPayment($subscription, $charge) ? 'succeeded' : 'skipped']++;
                    return;
                }

                if ($charge && $charge->status === SeoSubscriptionCharge::STATUS_FAILED) {
                    // The invoice may have been paid from the portal since.
                    if ($this->syncExternalPayment($subscription, $charge)) {
                        $summary['succeeded']++;
                        return;
                    }

                    if (! $charge->next_retry_at || $charge->next_retry_at->isFuture()) {
                        $summary['skipped']++;
                        return;
                    }
                }

                $summary['attempted']++;

                try {
                    $result = $this->chargeCurrentPeriod($subscription, SeoSubscriptionCharge::TRIGGER_AUTOMATIC);

                    if (! empty($result['payment_link_sent'])) {
                        $summary['links_sent']++;
                        return;
                    }

                    // 409: already paid or already being charged, nothing failed.
                    $summary[$result['success'] ? 'succeeded' : ($result['status_code'] === 409 ? 'skipped' : 'failed')]++;
                } catch (\Throwable $e) {
                    $summary['failed']++;
                    logger()->error("SEO subscription renewal crashed for subscription {$subscription->id}", [
                        'error' => $e->getMessage(),
                    ]);
                }
            });

        return $summary;
    }

    /**
     * Sends the "your subscription renews soon" email once per period, the
     * configured number of days before the renewal.
     */
    public function sendDueReminders(): int
    {
        $sent  = 0;
        $today = BillingCalendar::today();

        SeoPackageSubscription::query()
            ->with(['user', 'paymentProfile'])
            ->where('status', 'active')
            ->where('auto_renew', true)
            ->where('payment_status', SeoPackageSubscription::PAYMENT_STATUS_CURRENT)
            ->where('client_emails_enabled', true)
            ->whereNotNull('reminder_days_before')
            ->where('reminder_days_before', '>', 0)
            ->whereDate('next_billing_date', '>', $today->toDateString())
            ->whereDate('next_billing_date', '<=', $today->copy()->addDays(SeoPackageSubscription::MAX_REMINDER_DAYS)->toDateString())
            ->lazyById(100)
            ->each(function (SeoPackageSubscription $subscription) use ($today, &$sent) {
                $billing_date = $subscription->next_billing_date;

                if ($subscription->last_reminder_sent_for?->isSameDay($billing_date)) {
                    return;
                }

                if ($today->diffInDays($billing_date) > $subscription->reminder_days_before) {
                    return;
                }

                if ($subscription->ends_at && $billing_date->gt($subscription->ends_at)) {
                    return;
                }

                $this->sendClientEmail($subscription, SeoSubscriptionBillingEmail::VARIANT_RENEWAL_REMINDER);
                $subscription->update(['last_reminder_sent_for' => $billing_date->toDateString()]);
                $sent++;
            });

        return $sent;
    }

    /**
     * Subscriptions past their end date stop renewing and become expired.
     */
    public function expireEndedSubscriptions(): int
    {
        return SeoPackageSubscription::query()
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->whereDate('ends_at', '<', BillingCalendar::todayString())
            ->update([
                'status'     => 'expired',
                'auto_renew' => false,
                'updated_at' => now(),
            ]);
    }

    /**
     * Reconciles failed periods whose invoice has since been paid another way.
     */
    public function syncExternalPayments(SeoPackageSubscription $subscription): void
    {
        $subscription->charges()
            ->whereIn('status', SeoSubscriptionCharge::OPEN_STATUSES)
            ->whereNotNull('invoice_id')
            ->get()
            ->each(fn (SeoSubscriptionCharge $charge) => $this->syncExternalPayment($subscription, $charge));
    }

    public function resolvePaymentProfile(SeoPackageSubscription $subscription): ?PaymentProfile
    {
        $selected = $subscription->paymentProfile;

        if ($selected && $selected->user_id === $subscription->user_id && ! $this->card_payment_service->isPaymentProfileExpired($selected)) {
            return $selected;
        }

        return PaymentProfile::where('user_id', $subscription->user_id)
            ->orderByDesc('is_default')
            ->orderByDesc('created_at')
            ->get()
            ->first(fn (PaymentProfile $profile) => ! $this->card_payment_service->isPaymentProfileExpired($profile));
    }

    /**
     * Next charges for the admin overview: a short, human readable schedule.
     */
    public function upcomingSchedule(SeoPackageSubscription $subscription, int $count = 3): array
    {
        if (! $subscription->isActive() || ! $subscription->next_billing_date) {
            return [];
        }

        $schedule   = [];
        $date       = $subscription->next_billing_date->copy();
        $collection = $this->shouldCollectByPaymentLink($subscription, $this->resolvePaymentProfile($subscription))
            ? 'payment_link'
            : 'card';

        for ($i = 0; $i < $count; $i++) {
            if ($subscription->ends_at && $date->gt($subscription->ends_at)) {
                break;
            }

            $schedule[] = [
                'date'         => $date->toDateString(),
                'period_label' => $date->format('F Y'),
                'amount'       => $subscription->monthly_price,
                'collection'   => $collection,
            ];

            $date = SeoPackageSubscription::advanceByOneMonth($date, $subscription->anchorDay());
        }

        return $schedule;
    }

    /**
     * The paid period of this subscription that falls in the same calendar
     * month as $date, if any. A client pays at most once per month.
     */
    public function findPaidChargeForMonth(SeoPackageSubscription $subscription, \DateTimeInterface|string $date): ?SeoSubscriptionCharge
    {
        $month = Carbon::parse($date);

        return $subscription->charges()
            ->where('status', SeoSubscriptionCharge::STATUS_SUCCEEDED)
            ->whereYear('period_start', $month->year)
            ->whereMonth('period_start', $month->month)
            ->orderByDesc('period_start')
            ->first();
    }

    /**
     * Records the current period as paid outside the portal (bank transfer,
     * check, a manual invoice paid before the subscription existed). Nothing
     * is charged: a paid invoice and a transaction are created so the
     * payment shows in the client's invoices and in Transactions, and the
     * schedule moves to the next month so the renewal never bills it again.
     *
     * Returns ['success' => bool, 'message' => string, 'status_code' => int,
     *          'charge' => ?SeoSubscriptionCharge]
     */
    public function recordPeriodPaidOutside(
        SeoPackageSubscription $subscription,
        ?User $admin = null,
        ?string $reference = null,
    ): array {
        $lock = Cache::lock("seo-subscription-billing:{$subscription->id}", 120);

        if (! $lock->get()) {
            return $this->result(false, 'A charge for this subscription is already in progress.', 409);
        }

        try {
            $subscription->refresh();

            if (! $subscription->isActive()) {
                return $this->result(false, 'Only active subscriptions can record a payment.', 422);
            }

            $period_start = $this->ensureNextBillingDate($subscription);

            if ($paid = $this->findPaidChargeForMonth($subscription, $period_start)) {
                return $this->result(false, "{$paid->periodLabel()} is already paid.", 409, $paid);
            }

            $charge     = $this->periodCharge($subscription, $period_start, SeoSubscriptionCharge::TRIGGER_EXTERNAL);
            $actor_name = $admin ? ($admin->full_name ?: $admin->email) : 'System';

            // Only this month was paid outside: the shared invoice of a
            // payment link for several months no longer matches what is owed.
            if ($this->isOnSharedOpenInvoice($charge)) {
                $this->releaseInvoice(
                    $charge->invoice_id,
                    $admin,
                    "Invoice voided because {$charge->periodLabel()} was recorded as paid outside the portal by {$actor_name}. The other months are billed again on their own dates.",
                );
                $charge->refresh();
            }

            $invoice    = $this->resolvePeriodInvoice($subscription, $charge, $admin);
            $reference  = $this->nullIfBlank($reference);
            $period     = $charge->periodLabel();

            DB::transaction(function () use ($subscription, $charge, $invoice, $admin, $actor_name, $reference, $period) {
                if ($invoice->status !== 'paid') {
                    $invoice->update([
                        'status'         => 'paid',
                        'payment_method' => 'Manual Payment',
                        'date_paid'      => now(),
                    ]);

                    InvoiceHistory::create([
                        'invoice_id'     => $invoice->id,
                        'event'          => 'invoice paid',
                        'description'    => "SEO subscription payment for {$period} recorded as paid outside the portal by {$actor_name}."
                            . ($reference ? " Note: {$reference}." : ''),
                        'actor_id'       => $admin?->id,
                        'actor_name'     => $actor_name,
                        'actor_initials' => $this->buildInitials($actor_name),
                        'actor_type'     => $admin ? 'admin' : 'system',
                    ]);

                    Transaction::create([
                        'user_id'        => $subscription->user_id,
                        'type'           => 'purchase',
                        'status'         => 'success',
                        'amount'         => $charge->amount,
                        'payment_method' => 'manual',
                        'invoice_id'     => (string) $invoice->id,
                        'description'    => "SEO subscription {$period}, invoice {$invoice->invoice_number} paid outside the portal."
                            . ($reference ? " Note: {$reference}." : ''),
                        'metadata'       => [
                            'seo_subscription_id'        => (string) $subscription->id,
                            'seo_subscription_charge_id' => (string) $charge->id,
                            'billing_period'             => $charge->period_start->toDateString(),
                            'charge_trigger'             => SeoSubscriptionCharge::TRIGGER_EXTERNAL,
                            'recorded_by_admin_id'       => $admin ? (string) $admin->id : '',
                            'reference'                  => $reference ?? '',
                        ],
                    ]);
                }

                $charge->fill([
                    'status'          => SeoSubscriptionCharge::STATUS_SUCCEEDED,
                    'trigger'         => SeoSubscriptionCharge::TRIGGER_EXTERNAL,
                    'charged_by_id'   => $admin?->id,
                    'paid_at'         => now(),
                    'next_retry_at'   => null,
                    'failure_code'    => null,
                    'failure_message' => null,
                ])->save();

                $this->advanceBillingDate($subscription, $charge);
            });

            return $this->result(true, "{$period} was recorded as paid. The client will not be charged for it.", 200, $charge->refresh());
        } finally {
            $lock->release();
        }
    }

    // ── Payment links ───────────────────────────────────────────────────────

    /**
     * Emails the client an invoice with a secure payment link (or only
     * creates the link, for the admin to share another way). Nothing is
     * charged: the client pays with any card, no login needed, and every
     * period on the invoice is marked paid as soon as it is paid.
     *
     * $months bills that many upcoming months, starting with the current
     * period, on one invoice so the client can pay ahead. Sending the same
     * months again is a reminder and reuses the invoice; a different number
     * of months voids the open invoice and issues a new one, so the client
     * only ever has one invoice to pay for those months.
     *
     * Returns ['success' => bool, 'message' => string, 'status_code' => int,
     *          'charge' => ?SeoSubscriptionCharge, 'payment_url' => ?string]
     */
    public function sendPaymentLink(
        SeoPackageSubscription $subscription,
        ?User $admin = null,
        bool $send_email = true,
        int $months = 1,
    ): array {
        $months = max(1, min(self::MAX_PAYMENT_LINK_MONTHS, $months));
        $lock   = Cache::lock("seo-subscription-billing:{$subscription->id}", 120);

        if (! $lock->get()) {
            return $this->result(false, 'A charge for this subscription is already in progress.', 409);
        }

        try {
            $subscription->refresh();

            if (! $subscription->isActive()) {
                return $this->result(false, 'Payment links can only be sent for active subscriptions.', 422);
            }

            if ($subscription->monthly_price < 0.5) {
                return $this->result(false, 'The monthly price is below the minimum card payment of $0.50.', 422);
            }

            $period_start = $this->ensureNextBillingDate($subscription);

            if ($subscription->ends_at && $period_start->gt($subscription->ends_at)) {
                return $this->result(false, 'This subscription ends before the next billing period, so there is nothing left to bill.', 422);
            }

            $period_starts = [];
            $date          = $period_start->copy();

            for ($i = 0; $i < $months; $i++) {
                if ($subscription->ends_at && $date->gt($subscription->ends_at)) {
                    break;
                }

                if ($paid = $this->findPaidChargeForMonth($subscription, $date)) {
                    return $this->result(
                        false,
                        $i === 0
                            ? "{$paid->periodLabel()} is already paid, so there is nothing to send."
                            : "{$paid->periodLabel()} is already paid. Choose fewer months to bill ahead.",
                        409,
                        $paid,
                    );
                }

                $period_starts[] = $date->copy();
                $date            = SeoPackageSubscription::advanceByOneMonth($date, $subscription->anchorDay());
            }

            if (count($period_starts) < $months) {
                $available = count($period_starts);

                return $this->result(
                    false,
                    "This subscription ends on {$subscription->ends_at->format('M j, Y')}, so only {$available} month" . ($available === 1 ? '' : 's') . ' can be billed ahead.',
                    422,
                );
            }

            $charges = collect($period_starts)
                ->map(fn (Carbon $start) => $this->periodCharge($subscription, $start, SeoSubscriptionCharge::TRIGGER_MANUAL))
                ->values();

            $invoice = $this->resolveLinkInvoice($subscription, $charges, $admin);

            if ($invoice->status === 'paid') {
                $this->invoiceOpenCharges($invoice)
                    ->each(fn (SeoSubscriptionCharge $charge) => $this->markChargePaidExternally($subscription, $charge, $invoice));

                return $this->result(false, "The {$this->periodsLabel($charges)} invoice is already paid, so there is nothing to send.", 409, $charges->first()->refresh());
            }

            return $this->deliverInvoiceLink($subscription, $charges->each->refresh(), $invoice, SeoSubscriptionCharge::TRIGGER_MANUAL, $admin, $send_email);
        } finally {
            $lock->release();
        }
    }

    /**
     * Public pay page of an invoice: /invoices/{unique_id}/pay?token=...
     * The share key is created on first use. $force_sharing turns sharing
     * back on when an admin had disabled it, because the admin explicitly
     * chose to collect this invoice by payment link.
     */
    public function paymentLinkFor(Invoice $invoice, bool $force_sharing = false): ?string
    {
        $updates = [];

        if (! $invoice->share_key) {
            $updates['share_key'] = $this->generateShareKey();
        }

        if ($force_sharing && ! $invoice->sharing_enabled) {
            $updates['sharing_enabled'] = true;
        }

        if ($updates) {
            $invoice->forceFill($updates)->save();
        }

        if (! $invoice->sharing_enabled) {
            return null;
        }

        return FrontendUrl::to('/invoices/' . $invoice->unique_id . '/pay?token=' . $invoice->share_key);
    }

    /**
     * Link to pay the current, still open period. Shown to admins on the
     * subscription page so they can copy it. Null when nothing is open.
     */
    public function currentPaymentLink(SeoPackageSubscription $subscription): ?array
    {
        if (! $subscription->isActive() || ! $subscription->next_billing_date) {
            return null;
        }

        $charge = $subscription->charges()
            ->whereDate('period_start', $subscription->next_billing_date->toDateString())
            ->whereIn('status', SeoSubscriptionCharge::OPEN_STATUSES)
            ->whereNotNull('invoice_id')
            ->first();

        $invoice = $charge?->invoice;

        if (! $invoice || ! in_array($invoice->status, ['unpaid', 'overdue'], true) || ! $invoice->sharing_enabled || ! $invoice->share_key) {
            return null;
        }

        // A payment link that bills several months ahead covers them all.
        $covered = SeoSubscriptionCharge::where('invoice_id', $invoice->id)->orderBy('period_start')->get();
        $months  = max(1, $covered->count());

        return [
            'url'            => $this->paymentLinkFor($invoice),
            'charge_id'      => $charge->id,
            'period_label'   => $months > 1 ? $this->periodsLabel($covered) : $charge->periodLabel(),
            'amount'         => $months > 1 ? (float) $invoice->total_amount : (float) $charge->amount,
            'months'         => $months,
            'invoice_id'     => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'sent_at'        => $charge->payment_link_sent_at?->toIso8601String(),
            'sent_count'     => (int) $charge->payment_link_sent_count,
        ];
    }

    /**
     * Called when any invoice becomes paid (public payment link, the client
     * portal, an admin marking it paid). When it is the invoice of an open
     * subscription period, the period is marked paid and the schedule moves
     * to the next month right away, instead of on the next billing run.
     */
    public function handleInvoicePaid(Invoice $invoice): void
    {
        $charge = $this->invoiceOpenCharges($invoice)->first();

        if (! $charge) {
            return;
        }

        // A charge or a manual "paid outside" is running for this
        // subscription right now and records the payment itself.
        $lock = Cache::lock("seo-subscription-billing:{$charge->seo_package_subscription_id}", 30);

        if (! $lock->get()) {
            return;
        }

        try {
            $subscription = $charge->subscription;
            $invoice      = $invoice->fresh();

            if (! $subscription || ! $invoice || $invoice->status !== 'paid') {
                return;
            }

            // Oldest first, so the schedule moves forward one month at a time.
            $charges          = $this->invoiceOpenCharges($invoice);
            $was_payment_link = $charges->contains(fn (SeoSubscriptionCharge $open) => $open->payment_link_sent_at !== null);

            foreach ($charges as $open_charge) {
                $this->markChargePaidExternally($subscription, $open_charge, $invoice);
            }

            if ($was_payment_link && $charges->isNotEmpty()) {
                $this->notifyAdminsOfPaymentLinkPaid($subscription, $charges, $invoice);
            }
        } finally {
            $lock->release();
        }
    }

    // ── Internals ───────────────────────────────────────────────────────────

    /**
     * True when this renewal is collected by payment link instead of a card:
     * always for "payment_link", and for "card_or_payment_link" when the
     * client has no valid card.
     */
    private function shouldCollectByPaymentLink(SeoPackageSubscription $subscription, ?PaymentProfile $payment_profile): bool
    {
        if ($subscription->usesPaymentLinkOnly()) {
            return true;
        }

        return $subscription->canFallBackToPaymentLink() && ! $payment_profile;
    }

    /**
     * Makes the period's invoice payable by link, emails it to the client
     * when asked, and records it on the period. Used by automatic renewals.
     */
    private function deliverPaymentLink(
        SeoPackageSubscription $subscription,
        SeoSubscriptionCharge $charge,
        Invoice $invoice,
        string $trigger,
        ?User $admin,
        bool $send_email,
    ): array {
        return $this->deliverInvoiceLink($subscription, collect([$charge]), $invoice, $trigger, $admin, $send_email);
    }

    /**
     * Makes the invoice payable by link, emails it to the client when asked,
     * and records it on every period it covers. A period that is still
     * pending becomes "awaiting payment"; a declined one keeps its status so
     * the decline stays visible, the link is an extra way to pay.
     *
     * Payment link emails ignore client_emails_enabled: they are how the
     * client pays, so they are always sent when send_email is true.
     */
    private function deliverInvoiceLink(
        SeoPackageSubscription $subscription,
        Collection $charges,
        Invoice $invoice,
        string $trigger,
        ?User $admin,
        bool $send_email,
    ): array {
        $charges     = $charges->sortBy(fn (SeoSubscriptionCharge $charge) => $charge->period_start->timestamp)->values();
        $payment_url = $this->paymentLinkFor($invoice, true);
        $is_reminder = $charges->contains(fn (SeoSubscriptionCharge $charge) => (int) $charge->payment_link_sent_count > 0);
        $months      = $charges->count();
        $period      = $this->periodsLabel($charges);

        foreach ($charges as $charge) {
            $updates = [
                'trigger'       => $charge->attempt_count > 0 ? $charge->trigger : $trigger,
                'charged_by_id' => $admin?->id ?? $charge->charged_by_id,
            ];

            if (in_array($charge->status, [SeoSubscriptionCharge::STATUS_PENDING, SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT], true)) {
                $updates['status'] = SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT;
            }

            // Paying ahead by link replaces the card retries of a declined
            // month, so the card is never charged for a month on this invoice.
            if ($months > 1) {
                $updates['next_retry_at'] = null;
            }

            if ($send_email) {
                $updates['payment_link_sent_at']    = now();
                $updates['payment_link_sent_count'] = (int) $charge->payment_link_sent_count + 1;
            }

            $charge->fill($updates)->save();
        }

        if ($send_email) {
            $this->sendPaymentLinkEmail($subscription, $charges, $invoice, $payment_url, $is_reminder);

            $actor_name = $admin ? ($admin->full_name ?: $admin->email) : 'System';
            $what       = $months > 1 ? "{$months} months ({$period})" : $period;

            InvoiceHistory::create([
                'invoice_id'     => $invoice->id,
                'event'          => $is_reminder ? 'payment link resent' : 'payment link sent',
                'description'    => ($trigger === SeoSubscriptionCharge::TRIGGER_AUTOMATIC
                    ? "SEO subscription renewal for {$period}: invoice payment link emailed to the client."
                    : "Invoice payment link for {$what} emailed to the client by {$actor_name}.")
                    . ($is_reminder ? ' Sent as a reminder.' : ''),
                'actor_id'       => $admin?->id,
                'actor_name'     => $actor_name,
                'actor_initials' => $this->buildInitials($actor_name),
                'actor_type'     => $admin ? 'admin' : 'system',
            ]);
        }

        if ($trigger === SeoSubscriptionCharge::TRIGGER_AUTOMATIC) {
            $this->notifyAdminsOfPaymentLinkSent($subscription, $charges->first());
        }

        $client_email = $subscription->user?->email ?? 'the client';
        $what         = $months > 1 ? "{$months} months ({$period})" : $period;
        $message      = $send_email
            ? ($is_reminder
                ? "Payment link for {$what} sent again to {$client_email}."
                : "Payment link for {$what} sent to {$client_email}.")
            : "Payment link for {$what} is ready to share. No email was sent.";

        return [
            ...$this->result(true, $message, 200, $charges->first()->refresh()),
            'payment_url'       => $payment_url,
            'payment_link_sent' => $send_email,
        ];
    }

    private function sendPaymentLinkEmail(
        SeoPackageSubscription $subscription,
        Collection $charges,
        Invoice $invoice,
        ?string $payment_url,
        bool $is_reminder,
    ): void {
        $first  = $charges->first();
        $last   = $charges->last();
        $months = $charges->count();

        try {
            $subscription->loadMissing('user');
            $client = $subscription->user;

            if (! $client || ! $client->email || ! $payment_url) {
                return;
            }

            $due_date = $invoice->date_due ?? $first->period_start;

            SendEmailJob::dispatch(
                new SeoSubscriptionPaymentLinkEmail(
                    client_first_name: (string) ($client->first_name ?: ''),
                    client_email:      $client->email,
                    plan_name:         $subscription->displayPlanName(),
                    amount:            '$' . $this->money((float) $invoice->total_amount),
                    period_label:      $this->periodsLabel($charges),
                    period_range:      $first->period_start->format('M j, Y') . ' to ' . $last->period_end->format('M j, Y'),
                    item_name:         $months > 1
                        ? "{$months} months - {$subscription->invoiceItemLabel()}"
                        : $first->period_start->format('F') . ' - ' . $subscription->invoiceItemLabel(),
                    invoice_number:    (string) $invoice->invoice_number,
                    issued_date:       ($invoice->date_issued ?? now())->format('M j, Y'),
                    due_date:          Carbon::parse($due_date)->format('M j, Y'),
                    payment_url:       $payment_url,
                    support_url:       FrontendUrl::to('/support'),
                    is_reminder:       $is_reminder,
                    months:            $months,
                ),
                $client->email,
            );
        } catch (\Throwable $e) {
            logger()->warning("Failed to queue the SEO subscription payment link email for charge {$first?->id}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function notifyAdminsOfPaymentLinkSent(SeoPackageSubscription $subscription, SeoSubscriptionCharge $charge): void
    {
        $client_name = $subscription->user?->full_name ?: ($subscription->user?->email ?? 'A client');

        $this->notifyAdminsInApp(
            $subscription,
            "SEO subscription renewal for {$client_name} ({$charge->periodLabel()}, \${$this->money($charge->amount)}): the invoice payment link was emailed to the client.",
        );
    }

    private function notifyAdminsOfPaymentLinkPaid(SeoPackageSubscription $subscription, Collection $charges, Invoice $invoice): void
    {
        $client_name = $subscription->user?->full_name ?: ($subscription->user?->email ?? 'A client');
        $months      = $charges->count();
        $what        = $months > 1
            ? "{$months} months ({$this->periodsLabel($charges)}) of the SEO subscription"
            : "the {$this->periodsLabel($charges)} SEO subscription invoice";

        $this->notifyAdminsInApp(
            $subscription,
            "{$client_name} paid {$what} (\${$this->money((float) $invoice->total_amount)}) with the payment link.",
        );
    }

    private function notifyAdminsInApp(SeoPackageSubscription $subscription, string $message): void
    {
        try {
            $recipients  = EmailNotificationSettingService::resolveAdminRecipients();
            $admin_users = User::whereIn('email', array_column($recipients, 'email'))
                ->where('is_active', true)
                ->get();

            foreach ($admin_users as $admin_user) {
                $this->notification_service->createNotification(
                    user: $admin_user,
                    type: 'invoice',
                    message: $message,
                    extra: ['link' => '/admin/seo-packages-subscriptions/' . $subscription->id],
                );
            }
        } catch (\Throwable $e) {
            logger()->warning("Failed to notify admins about SEO subscription {$subscription->id}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function generateShareKey(): string
    {
        do {
            $key = Str::random(48);
        } while (Invoice::where('share_key', $key)->exists());

        return $key;
    }

    /**
     * Moves next_billing_date past every month that is already paid and
     * returns the new date. Capped so bad data can never loop forever.
     */
    private function skipPaidMonths(SeoPackageSubscription $subscription): Carbon
    {
        $anchor = $subscription->anchorDay();
        $date   = $subscription->next_billing_date->copy()->startOfDay();

        for ($i = 0; $i < 24 && $this->findPaidChargeForMonth($subscription, $date); $i++) {
            $date = SeoPackageSubscription::advanceByOneMonth($date, $anchor);
        }

        $subscription->update(['next_billing_date' => $date->toDateString()]);

        return $date;
    }

    /**
     * A declined card attempt, listed in Transactions as a failed purchase
     * so every charge made for a subscription can be audited in one place.
     */
    private function recordFailedTransaction(
        SeoPackageSubscription $subscription,
        SeoSubscriptionCharge $charge,
        Invoice $invoice,
        array $charge_result,
        string $trigger,
    ): void {
        try {
            Transaction::create([
                'user_id'           => $subscription->user_id,
                'type'              => 'failed_purchase',
                'status'            => 'failed',
                'amount'            => $charge->amount,
                'payment_method'    => 'credit_card',
                'payment_intent_id' => $charge_result['payment_intent_id'] ?? null,
                'invoice_id'        => (string) $invoice->id,
                'description'       => ($trigger === SeoSubscriptionCharge::TRIGGER_AUTOMATIC ? 'SEO subscription auto renewal' : 'SEO subscription charge')
                    . " for {$charge->periodLabel()} declined on card on file ({$charge->card_label}), attempt {$charge->attempt_count}.",
                'error_message'     => $charge_result['message'] ?? 'The card could not be charged.',
                'metadata'          => [
                    'seo_subscription_id'        => (string) $subscription->id,
                    'seo_subscription_charge_id' => (string) $charge->id,
                    'billing_period'             => $charge->period_start->toDateString(),
                    'charge_trigger'             => $trigger,
                    'failure_code'               => $charge_result['error_code'] ?? 'card_declined',
                ],
            ]);
        } catch (\Throwable $e) {
            logger()->warning("Failed to record the declined transaction for SEO subscription charge {$charge->id}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function handleFailure(
        SeoPackageSubscription $subscription,
        SeoSubscriptionCharge $charge,
        Invoice $invoice,
        array $charge_result,
        string $trigger,
    ): array {
        $error_code   = $charge_result['error_code'] ?? 'card_declined';
        $message      = $charge_result['message'] ?? 'The card could not be charged.';
        $is_final     = in_array($error_code, self::NON_RETRYABLE_ERROR_CODES, true)
            || $charge->attempt_count > count(self::RETRY_SCHEDULE_DAYS);
        $retry_in     = self::RETRY_SCHEDULE_DAYS[$charge->attempt_count - 1] ?? null;
        $is_first     = $charge->attempt_count <= 1;

        $charge->fill([
            'status'            => SeoSubscriptionCharge::STATUS_FAILED,
            'failure_code'      => $error_code,
            'failure_message'   => $message,
            'payment_intent_id' => $charge_result['payment_intent_id'] ?? $charge->payment_intent_id,
            // Only auto renewing subscriptions are retried automatically.
            'next_retry_at'     => ! $is_final && $retry_in !== null && $subscription->auto_renew ? now()->addDays($retry_in) : null,
        ])->save();

        $subscription->update(['payment_status' => SeoPackageSubscription::PAYMENT_STATUS_PAST_DUE]);

        InvoiceHistory::create([
            'invoice_id'     => $invoice->id,
            'event'          => 'payment failed',
            'description'    => "SEO subscription charge for {$charge->periodLabel()} failed (attempt {$charge->attempt_count}): {$message}",
            'actor_id'       => $charge->charged_by_id,
            'actor_name'     => 'System',
            'actor_initials' => 'SY',
            'actor_type'     => 'system',
        ]);

        // Automatic renewals tell the client on the first and the final
        // failure only. When an admin charges manually they see the result
        // right away and decide whether to contact the client.
        if ($trigger === SeoSubscriptionCharge::TRIGGER_AUTOMATIC) {
            $is_final_attempt = $charge->next_retry_at === null;

            if ($is_final_attempt && $subscription->canFallBackToPaymentLink()) {
                // No more retries: the client gets the invoice payment link
                // instead, which also explains what to do.
                $this->deliverPaymentLink($subscription->refresh(), $charge, $invoice, $trigger, null, true);
            } elseif ($is_first || $is_final_attempt) {
                $this->sendClientEmail($subscription->refresh(), SeoSubscriptionBillingEmail::VARIANT_PAYMENT_FAILED, $charge, $invoice);
            }

            $this->notifyAdminsOfFailure($subscription, $charge);
            $this->notifyAdminsByEmail($charge, AdminSeoSubscriptionBillingNotification::VARIANT_PAYMENT_FAILED);
        }

        return $this->result(false, $message, 402, $charge->refresh());
    }

    private function markChargePaidExternally(SeoPackageSubscription $subscription, SeoSubscriptionCharge $charge, Invoice $invoice): void
    {
        $charge->fill([
            'status'            => SeoSubscriptionCharge::STATUS_SUCCEEDED,
            'paid_at'           => $invoice->date_paid ?? now(),
            'payment_intent_id' => $invoice->payment_intent_id ?? $charge->payment_intent_id,
            'next_retry_at'     => null,
            'failure_code'      => null,
            'failure_message'   => null,
            'trigger'           => $charge->attempt_count > 0 ? $charge->trigger : SeoSubscriptionCharge::TRIGGER_EXTERNAL,
        ])->save();

        $this->advanceBillingDate($subscription, $charge);
    }

    private function syncExternalPayment(SeoPackageSubscription $subscription, SeoSubscriptionCharge $charge): bool
    {
        $invoice = $charge->invoice_id ? Invoice::find($charge->invoice_id) : null;

        if (! $invoice || $invoice->status !== 'paid') {
            return false;
        }

        // Every month on the invoice is paid, oldest first.
        $charges = $this->invoiceOpenCharges($invoice);

        if ($charges->isEmpty()) {
            $charges = collect([$charge]);
        }

        foreach ($charges as $open_charge) {
            $this->markChargePaidExternally($subscription, $open_charge, $invoice);
        }

        return true;
    }

    /**
     * Moves the schedule to the next period once this one is paid. Only
     * moves forward, and only when the paid period is the current one.
     */
    private function advanceBillingDate(SeoPackageSubscription $subscription, SeoSubscriptionCharge $charge): void
    {
        $subscription->refresh();

        $updates = ['payment_status' => SeoPackageSubscription::PAYMENT_STATUS_CURRENT];

        if (! $subscription->next_billing_date || $subscription->next_billing_date->lte($charge->period_start)) {
            $updates['next_billing_date'] = SeoPackageSubscription::advanceByOneMonth(
                $charge->period_start,
                $subscription->anchorDay()
            )->toDateString();
        }

        // Another period may still be unpaid if the schedule was moved by hand.
        $has_other_failed = $subscription->charges()
            ->where('id', '!=', $charge->id)
            ->where('status', SeoSubscriptionCharge::STATUS_FAILED)
            ->exists();

        if ($has_other_failed) {
            $updates['payment_status'] = SeoPackageSubscription::PAYMENT_STATUS_PAST_DUE;
        }

        $subscription->update($updates);
    }

    private function ensureNextBillingDate(SeoPackageSubscription $subscription): Carbon
    {
        if ($subscription->next_billing_date) {
            return $subscription->next_billing_date->copy()->startOfDay();
        }

        $today = BillingCalendar::today();

        $subscription->update([
            'next_billing_date'  => $today->toDateString(),
            'billing_anchor_day' => $subscription->billing_anchor_day ?: $today->day,
        ]);

        return $today;
    }

    /**
     * Reuses the period's invoice when it is still payable, otherwise issues
     * a new one, built exactly like an invoice created by hand in the admin.
     */
    private function resolvePeriodInvoice(SeoPackageSubscription $subscription, SeoSubscriptionCharge $charge, ?User $admin): Invoice
    {
        $existing = $charge->invoice_id ? Invoice::find($charge->invoice_id) : null;

        if ($existing && in_array($existing->status, ['unpaid', 'overdue', 'paid'], true)) {
            return $existing;
        }

        return $this->createPeriodsInvoice($subscription, collect([$charge]), $admin);
    }

    /**
     * The invoice a payment link collects for these periods. When the
     * periods already share one payable invoice that covers exactly them,
     * it is reused (the email is a reminder). Otherwise their open invoices
     * are voided and one new invoice is issued for all of them.
     */
    private function resolveLinkInvoice(SeoPackageSubscription $subscription, Collection $charges, ?User $admin): Invoice
    {
        $invoice_ids = $charges->pluck('invoice_id')->filter()->unique()->values();

        if ($invoice_ids->count() === 1 && $charges->every(fn (SeoSubscriptionCharge $charge) => $charge->invoice_id)) {
            $existing = Invoice::find($invoice_ids->first());

            $covered_ids = $existing
                ? SeoSubscriptionCharge::where('invoice_id', $existing->id)->pluck('id')->sort()->values()->all()
                : [];

            if ($existing
                && in_array($existing->status, ['unpaid', 'overdue', 'paid'], true)
                && $covered_ids === $charges->pluck('id')->sort()->values()->all()) {
                return $existing;
            }
        }

        $months = $charges->count();
        $reason = $months > 1
            ? "Invoice voided and replaced by one invoice for {$months} months ({$this->periodsLabel($charges)}), sent with a payment link."
            : "Invoice voided and replaced by a new invoice for {$this->periodsLabel($charges)}, sent with a payment link.";

        foreach ($invoice_ids as $invoice_id) {
            $this->releaseInvoice($invoice_id, $admin, $reason);
        }

        return $this->createPeriodsInvoice($subscription, $charges->each->refresh(), $admin);
    }

    /**
     * Issues one invoice for the given periods, one line per month, and
     * links every period to it.
     */
    private function createPeriodsInvoice(SeoPackageSubscription $subscription, Collection $charges, ?User $admin): Invoice
    {
        $charges      = $charges->sortBy(fn (SeoSubscriptionCharge $charge) => $charge->period_start->timestamp)->values();
        $first        = $charges->first();
        $months       = $charges->count();
        $client       = $subscription->user()->with(['billingAddress', 'organization'])->first();
        $amount       = round((float) $charges->sum(fn (SeoSubscriptionCharge $charge) => (float) $charge->amount), 2);
        $period_label = $this->periodsLabel($charges);
        $plan_name    = $subscription->displayPlanName();

        $line_items = $charges->map(fn (SeoSubscriptionCharge $charge) => [
            'item_name'        => $charge->period_start->format('F') . ' - ' . $subscription->invoiceItemLabel(),
            'description'      => $subscription->invoice_item_description
                ?: "{$plan_name}, service period {$charge->period_start->format('M j, Y')} to {$charge->period_end->format('M j, Y')}.",
            'price'            => round((float) $charge->amount, 2),
            'quantity'         => 1,
            'discount_percent' => 0,
            'item_total'       => round((float) $charge->amount, 2),
        ])->all();

        $notes = $months > 1
            ? "Payment in advance for {$months} months of your {$plan_name} subscription ({$period_label})."
            : "Monthly payment for your {$plan_name} subscription ({$period_label}).";

        $history = $months > 1
            ? "Invoice generated for {$months} months of the SEO subscription paid in advance ({$period_label})."
            : "Invoice generated for the SEO subscription period {$period_label}.";

        $invoice = $this->invoice_number_generator->transact(function () use ($client, $first, $amount, $line_items, $notes, $history, $admin) {
            $invoice = Invoice::create([
                'unique_id'       => strtoupper(bin2hex(random_bytes(4))),
                'invoice_number'  => $this->invoice_number_generator->next(),
                'user_id'         => $client->id,
                'status'          => 'unpaid',
                'payment_method'  => 'Credit Card',
                'currency_type'   => 'usd',
                'subtotal_amount' => $amount,
                'discount_amount' => 0.0,
                'discount_type'   => null,
                'total_amount'    => $amount,
                'credit_amount'   => 0.0,
                'notes'           => $notes,
                'date_issued'     => now(),
                'date_due'        => $first->period_start->copy()->endOfDay(),
                'date_paid'       => null,
            ]);

            foreach ($line_items as $line_item) {
                $invoice->lineItems()->create($line_item);
            }

            $billing = $client->billingAddress;

            $invoice->billedTo()->create([
                'company_name'        => $billing?->company ?? $client->organization?->name,
                'company_description' => $client->job_title ?? null,
                'address_line_1'      => $billing?->address ?? null,
                'address_line_2'      => $billing?->address_line_2 ?? null,
                'state'               => $billing?->state_province ?? null,
                'country'             => $billing?->country ?? null,
            ]);

            $actor_name = $admin ? ($admin->full_name ?? $admin->email) : 'System';

            InvoiceHistory::create([
                'invoice_id'     => $invoice->id,
                'event'          => 'invoice created',
                'description'    => $history,
                'actor_id'       => $admin?->id,
                'actor_name'     => $actor_name,
                'actor_initials' => $this->buildInitials($actor_name),
                'actor_type'     => $admin ? 'admin' : 'system',
            ]);

            return $invoice;
        });

        SeoSubscriptionCharge::whereIn('id', $charges->pluck('id'))->update(['invoice_id' => $invoice->id]);
        $charges->each(fn (SeoSubscriptionCharge $charge) => $charge->setAttribute('invoice_id', $invoice->id));

        return $invoice;
    }

    /**
     * The charge row of the period starting on $period_start, created when
     * the period was never billed. One row per period (unique index).
     */
    private function periodCharge(SeoPackageSubscription $subscription, Carbon $period_start, string $trigger): SeoSubscriptionCharge
    {
        return $subscription->charges()
            ->whereDate('period_start', $period_start->toDateString())
            ->first()
            ?? SeoSubscriptionCharge::create([
                'seo_package_subscription_id' => $subscription->id,
                'user_id'                     => $subscription->user_id,
                'period_start'                => $period_start->toDateString(),
                'period_end'                  => $subscription->periodEndFor($period_start)->toDateString(),
                'amount'                      => $subscription->monthly_price,
                'status'                      => SeoSubscriptionCharge::STATUS_PENDING,
                'trigger'                     => $trigger,
            ]);
    }

    /**
     * Open periods billed on this invoice, oldest first.
     */
    private function invoiceOpenCharges(Invoice $invoice): Collection
    {
        return SeoSubscriptionCharge::where('invoice_id', $invoice->id)
            ->whereIn('status', SeoSubscriptionCharge::OPEN_STATUSES)
            ->orderBy('period_start')
            ->get();
    }

    /**
     * True when the period is on a payable invoice shared with other months
     * (a payment link that bills several months ahead).
     */
    private function isOnSharedOpenInvoice(SeoSubscriptionCharge $charge): bool
    {
        if (! $charge->invoice_id) {
            return false;
        }

        $invoice = Invoice::find($charge->invoice_id);

        return $invoice
            && in_array($invoice->status, ['unpaid', 'overdue'], true)
            && SeoSubscriptionCharge::where('invoice_id', $invoice->id)->count() > 1;
    }

    /**
     * Voids an unpaid invoice and frees its open periods, so they can be
     * billed again on a new invoice. A paid invoice is never touched.
     */
    private function releaseInvoice(int|string $invoice_id, ?User $admin, string $reason): void
    {
        $invoice = Invoice::find($invoice_id);

        if ($invoice && ! in_array($invoice->status, ['unpaid', 'overdue', 'void'], true)) {
            return;
        }

        DB::transaction(function () use ($invoice, $invoice_id, $admin, $reason) {
            if ($invoice && $invoice->status !== 'void') {
                // The old pay link stops working right away.
                $invoice->forceFill(['status' => 'void', 'sharing_enabled' => false])->save();

                $actor_name = $admin ? ($admin->full_name ?: $admin->email) : 'System';

                InvoiceHistory::create([
                    'invoice_id'     => $invoice->id,
                    'event'          => 'invoice voided',
                    'description'    => $reason,
                    'actor_id'       => $admin?->id,
                    'actor_name'     => $actor_name,
                    'actor_initials' => $this->buildInitials($actor_name),
                    'actor_type'     => $admin ? 'admin' : 'system',
                ]);
            }

            SeoSubscriptionCharge::where('invoice_id', $invoice_id)
                ->whereIn('status', SeoSubscriptionCharge::OPEN_STATUSES)
                ->get()
                ->each(fn (SeoSubscriptionCharge $charge) => $charge->fill([
                    'invoice_id'              => null,
                    'status'                  => $charge->isAwaitingPayment() ? SeoSubscriptionCharge::STATUS_PENDING : $charge->status,
                    'payment_link_sent_at'    => null,
                    'payment_link_sent_count' => 0,
                ])->save());
        });
    }

    /**
     * "December 2026", or "January to March 2027" for several months.
     */
    private function periodsLabel(Collection $charges): string
    {
        $starts = $charges->pluck('period_start')->filter()->sortBy(fn ($date) => $date->timestamp)->values();
        $first  = $starts->first();
        $last   = $starts->last();

        if (! $first) {
            return '';
        }

        if ($first->isSameMonth($last)) {
            return $first->format('F Y');
        }

        return $first->year === $last->year
            ? $first->format('F') . ' to ' . $last->format('F Y')
            : $first->format('F Y') . ' to ' . $last->format('F Y');
    }

    private function sendClientEmail(
        SeoPackageSubscription $subscription,
        string $variant,
        ?SeoSubscriptionCharge $charge = null,
        ?Invoice $invoice = null,
    ): void {
        // Quiet subscriptions: the client gets no receipts, reminders or
        // payment notices. Payment link emails are sent separately.
        if (! $subscription->sendsClientEmails()) {
            return;
        }

        try {
            $subscription->loadMissing(['user', 'paymentProfile']);
            $client = $subscription->user;

            if (! $client || ! $client->email) {
                return;
            }

            $payment_profile = $charge?->payment_profile_id
                ? PaymentProfile::find($charge->payment_profile_id)
                : $this->resolvePaymentProfile($subscription);

            $card_label = $charge?->card_label
                ?? ($payment_profile ? $this->card_payment_service->formatCardLabel($payment_profile) : '');

            $billing_date = $charge?->period_start ?? $subscription->next_billing_date ?? now();
            $period_end   = $charge?->period_end ?? $subscription->periodEndFor($billing_date);

            // An unpaid invoice links to its public pay page, so the client
            // can pay without logging in or saving a card.
            $invoice_url = '';

            if ($invoice) {
                $invoice_url = ($invoice->status !== 'paid' ? $this->paymentLinkFor($invoice) : null)
                    ?? FrontendUrl::to('/invoices/' . $invoice->unique_id);
            }

            $payment_mode = $this->shouldCollectByPaymentLink($subscription, $payment_profile) ? 'payment_link' : 'card';

            SendEmailJob::dispatch(
                new SeoSubscriptionBillingEmail(
                    variant:           $variant,
                    client_first_name: (string) ($client->first_name ?: ''),
                    client_email:      $client->email,
                    plan_name:         $subscription->displayPlanName(),
                    amount:            '$' . $this->money($charge?->amount ?? $subscription->monthly_price),
                    period_label:      $billing_date->format('F Y'),
                    period_range:      $billing_date->format('M j, Y') . ' to ' . $period_end->format('M j, Y'),
                    billing_date:      $billing_date->format('F j, Y'),
                    next_billing_date: $subscription->next_billing_date?->format('F j, Y') ?? '',
                    card_brand:        strtolower((string) ($payment_profile?->card_brand ?? '')),
                    card_label:        $card_label,
                    invoice_number:    $invoice ? (string) $invoice->invoice_number : '',
                    invoice_url:       $invoice_url,
                    failure_reason:    $variant === SeoSubscriptionBillingEmail::VARIANT_PAYMENT_FAILED ? SeoSubscriptionPaymentHealthService::clientFacingFailureReason($charge?->failure_code) : '',
                    next_retry_date:   $charge?->next_retry_at?->format('F j, Y') ?? '',
                    paid_at:           $charge?->paid_at?->format('F j, Y') ?? '',
                    billing_url:       FrontendUrl::to('/billing'),
                    support_url:       FrontendUrl::to('/support'),
                    payment_mode:      $payment_mode,
                ),
                $client->email,
            );
        } catch (\Throwable $e) {
            logger()->warning("Failed to queue SEO subscription {$variant} email for subscription {$subscription->id}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function notifyAdminsOfFailure(SeoPackageSubscription $subscription, SeoSubscriptionCharge $charge): void
    {
        try {
            $subscription->loadMissing('user');
            $recipients  = EmailNotificationSettingService::resolveAdminRecipients();
            $admin_users = User::whereIn('email', array_column($recipients, 'email'))
                ->where('is_active', true)
                ->get();

            $client_name = $subscription->user?->full_name ?: ($subscription->user?->email ?? 'A client');
            $retry_text  = $charge->next_retry_at ? " Next retry on {$charge->next_retry_at->format('M j')}." : ' No more automatic retries.';

            foreach ($admin_users as $admin_user) {
                $this->notification_service->createNotification(
                    user: $admin_user,
                    type: 'invoice',
                    message: "SEO subscription payment failed for {$client_name} ({$charge->periodLabel()}, \${$this->money($charge->amount)}).{$retry_text}",
                    extra: ['link' => '/admin/seo-packages-subscriptions/' . $subscription->id],
                );
            }
        } catch (\Throwable $e) {
            logger()->warning("Failed to notify admins about SEO subscription charge {$charge->id}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Admin recipients from Email Notification Settings get their own email
     * for subscription payments (the generic "invoice paid" one is skipped).
     */
    private function notifyAdminsByEmail(SeoSubscriptionCharge $charge, string $variant): void
    {
        try {
            SendAdminSeoSubscriptionBillingNotificationJob::dispatch($charge->id, $variant);
        } catch (\Throwable $e) {
            logger()->warning("Failed to queue the admin SEO subscription {$variant} email for charge {$charge->id}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function notifyAdminsOfMissingPaymentMethod(SeoPackageSubscription $subscription): void
    {
        try {
            $recipients  = EmailNotificationSettingService::resolveAdminRecipients();
            $admin_users = User::whereIn('email', array_column($recipients, 'email'))
                ->where('is_active', true)
                ->get();

            $client_name = $subscription->user?->full_name ?: ($subscription->user?->email ?? 'A client');
            $renews_on   = $subscription->next_billing_date?->format('M j') ?? 'the next billing date';

            foreach ($admin_users as $admin_user) {
                $this->notification_service->createNotification(
                    user: $admin_user,
                    type: 'invoice',
                    message: "{$client_name} removed their last card. The SEO subscription renewal on {$renews_on} (\${$this->money($subscription->monthly_price)}) will fail unless a card is added.",
                    extra: ['link' => '/admin/seo-packages-subscriptions/' . $subscription->id],
                );
            }

            SendAdminSeoSubscriptionPaymentMethodAlertJob::dispatch($subscription->id);
        } catch (\Throwable $e) {
            logger()->warning("Failed to notify admins about the missing card on SEO subscription {$subscription->id}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function voidOpenInvoices(SeoPackageSubscription $subscription, ?User $admin): void
    {
        $actor_name = $admin ? ($admin->full_name ?: $admin->email) : 'System';

        foreach ($this->openInvoices($subscription) as $invoice) {
            $invoice->update(['status' => 'void']);

            InvoiceHistory::create([
                'invoice_id'     => $invoice->id,
                'event'          => 'invoice voided',
                'description'    => 'Invoice voided when the SEO subscription was cancelled.',
                'actor_id'       => $admin?->id,
                'actor_name'     => $actor_name,
                'actor_initials' => $this->buildInitials($actor_name),
                'actor_type'     => $admin ? 'admin' : 'system',
            ]);
        }

        // Nothing is owed anymore once the open invoices are voided.
        $subscription->update(['payment_status' => SeoPackageSubscription::PAYMENT_STATUS_CURRENT]);
    }

    private function resolvePlanName(array $data, ?SeoPackage $package): string
    {
        $custom_name = trim((string) ($data['custom_plan_name'] ?? ''));

        if ($custom_name !== '') {
            return $custom_name;
        }

        return $package?->name ?? 'Custom SEO Package';
    }

    private function nullIfBlank(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2);
    }

    private function result(bool $success, string $message, int $status_code, ?SeoSubscriptionCharge $charge = null): array
    {
        return compact('success', 'message', 'status_code', 'charge');
    }

    private function buildInitials(string $name): string
    {
        $parts = array_filter(explode(' ', trim($name)));

        if (count($parts) >= 2) {
            return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr(end($parts), 0, 1));
        }

        return strtoupper(mb_substr($name, 0, 2));
    }
}
