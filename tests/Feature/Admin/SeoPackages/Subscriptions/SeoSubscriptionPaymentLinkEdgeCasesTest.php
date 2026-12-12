<?php

namespace Tests\Feature\Admin\SeoPackages\Subscriptions;

use App\Jobs\SendEmailJob;
use App\Mail\SeoSubscriptionBillingEmail;
use App\Mail\SeoSubscriptionPaymentLinkEmail;
use App\Models\Invoice;
use App\Models\InvoiceHistory;
use App\Models\SeoPackageSubscription;
use App\Models\SeoSubscriptionCharge;
use App\Services\SeoSubscriptionBillingService;
use App\Services\SeoSubscriptionPaymentHealthService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Tests\Support\SeoSubscriptions\PaymentHealthTestCase;

/**
 * Edge cases of invoice payment links: settling the period when the invoice
 * is paid, the public pay link, guards of the admin endpoint, validation,
 * the detail summary, history entries and the data migration.
 */
class SeoSubscriptionPaymentLinkEdgeCasesTest extends PaymentHealthTestCase
{
    private function billing(): SeoSubscriptionBillingService
    {
        return app(SeoSubscriptionBillingService::class);
    }

    private function paymentLinkEmails(): Collection
    {
        return Bus::dispatched(SendEmailJob::class, fn (SendEmailJob $job) =>
            $job->mailable instanceof SeoSubscriptionPaymentLinkEmail
        );
    }

    private function billingEmailsOf(string $variant): Collection
    {
        return Bus::dispatched(SendEmailJob::class, fn (SendEmailJob $job) =>
            $job->mailable instanceof SeoSubscriptionBillingEmail && $job->mailable->variant === $variant
        );
    }

    private function neverChargeACard(): void
    {
        $this->mockStripe(fn (MockInterface $mock) => $mock->shouldNotReceive('chargeSavedCardOffSession'));
    }

    private function linkSubscription(array $overrides = []): SeoPackageSubscription
    {
        return $this->makeSubscriptionFor($this->client, array_merge([
            'renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
        ], $overrides));
    }

    /** A link renewal that already emailed the December invoice. */
    private function awaitingCharge(array $overrides = []): SeoSubscriptionCharge
    {
        $this->neverChargeACard();
        $this->linkSubscription($overrides);
        $this->runBilling();

        $charge = SeoSubscriptionCharge::firstOrFail();
        $this->assertSame(SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT, $charge->status);

        return $charge;
    }

    private function storePayload(array $overrides = []): array
    {
        return array_merge([
            'user_id'               => $this->client->id,
            'pricing_type'          => 'custom',
            'custom_price'          => 1500,
            'starts_at'             => '2026-12-01',
            'first_billing_date'    => '2026-12-01',
            'timezone'              => 'America/Denver',
            'auto_renew'            => true,
            'renewal_method'        => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
            'client_emails_enabled' => false,
        ], $overrides);
    }

    // ── Invoice paid ─────────────────────────────────────────────────────────

    public function test_an_admin_marking_the_invoice_paid_settles_the_period(): void
    {
        Event::fakeExcept(['eloquent.updated: ' . Invoice::class]);
        $charge = $this->awaitingCharge();

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/admin/invoices/{$charge->invoice_id}/mark-paid")
            ->assertOk();

        $this->assertSame(SeoSubscriptionCharge::STATUS_SUCCEEDED, $charge->fresh()->status);
        $this->assertSame('2027-01-01', $charge->subscription->fresh()->next_billing_date->toDateString());
    }

    public function test_a_paid_invoice_is_left_alone_while_a_billing_lock_is_held(): void
    {
        $charge  = $this->awaitingCharge();
        $invoice = Invoice::findOrFail($charge->invoice_id);
        $invoice->update(['status' => 'paid', 'date_paid' => now()]);

        $lock = Cache::lock("seo-subscription-billing:{$charge->seo_package_subscription_id}", 30);
        $this->assertTrue($lock->get());

        try {
            $this->billing()->handleInvoicePaid($invoice);
        } finally {
            $lock->release();
        }

        $this->assertSame(SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT, $charge->fresh()->status, 'The running charge records the payment itself.');

        // Once the lock is free the next billing run picks the payment up.
        $this->runBilling();
        $this->assertSame(SeoSubscriptionCharge::STATUS_SUCCEEDED, $charge->fresh()->status);
    }

    public function test_invoices_that_are_not_a_subscription_period_are_ignored(): void
    {
        $charge = $this->awaitingCharge();
        $other  = Invoice::findOrFail($charge->invoice_id)->replicate(['unique_id', 'invoice_number', 'share_key']);
        $other->unique_id      = 'OTHER' . bin2hex(random_bytes(3));
        $other->invoice_number = 999999;
        $other->status         = 'paid';
        $other->save();

        $this->billing()->handleInvoicePaid($other);

        $this->assertSame(SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT, $charge->fresh()->status);
    }

    public function test_an_already_settled_period_is_not_touched_again(): void
    {
        $charge  = $this->awaitingCharge();
        $invoice = Invoice::findOrFail($charge->invoice_id);
        $invoice->update(['status' => 'paid', 'date_paid' => now()]);
        $this->billing()->handleInvoicePaid($invoice);

        $settled = $charge->fresh();
        $next    = $settled->subscription->fresh()->next_billing_date->toDateString();

        $this->billing()->handleInvoicePaid($invoice->fresh());

        $this->assertSame($settled->updated_at->toIso8601String(), $charge->fresh()->updated_at->toIso8601String());
        $this->assertSame($next, $settled->subscription->fresh()->next_billing_date->toDateString(), 'The schedule moves only once.');
    }

    public function test_an_unpaid_invoice_does_not_settle_the_period(): void
    {
        $charge = $this->awaitingCharge();

        $this->billing()->handleInvoicePaid(Invoice::findOrFail($charge->invoice_id));

        $this->assertSame(SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT, $charge->fresh()->status);
    }

    // ── Public pay link ──────────────────────────────────────────────────────

    public function test_the_emailed_link_opens_the_public_invoice(): void
    {
        $charge  = $this->awaitingCharge();
        $invoice = Invoice::findOrFail($charge->invoice_id);

        $this->getJson("/api/invoices/{$invoice->unique_id}/view?token={$invoice->share_key}")->assertOk();
        $this->getJson("/api/invoices/{$invoice->unique_id}/view?token=wrong")->assertForbidden();
    }

    public function test_the_payment_link_respects_disabled_sharing_unless_forced(): void
    {
        $charge  = $this->awaitingCharge();
        $invoice = Invoice::findOrFail($charge->invoice_id);
        $invoice->update(['sharing_enabled' => false]);

        $this->assertNull($this->billing()->paymentLinkFor($invoice->fresh()));

        $url = $this->billing()->paymentLinkFor($invoice->fresh(), true);

        $this->assertStringContainsString("/invoices/{$invoice->unique_id}/pay?token={$invoice->share_key}", $url);
        $this->assertTrue($invoice->fresh()->sharing_enabled);
    }

    public function test_a_share_key_is_created_once_and_reused(): void
    {
        $charge  = $this->awaitingCharge();
        $invoice = Invoice::findOrFail($charge->invoice_id);
        $key     = $invoice->share_key;

        $this->billing()->paymentLinkFor($invoice);
        $this->billing()->paymentLinkFor($invoice->fresh(), true);

        $this->assertSame($key, $invoice->fresh()->share_key);
    }

    public function test_the_failure_email_links_to_the_public_pay_page(): void
    {
        $this->makeCardFor($this->client);
        $this->declineEveryCharge();
        $this->makeSubscriptionFor($this->client);

        $this->runBilling();

        $invoice = Invoice::findOrFail(SeoSubscriptionCharge::firstOrFail()->invoice_id);
        $job     = $this->billingEmailsOf(SeoSubscriptionBillingEmail::VARIANT_PAYMENT_FAILED)->first();

        $this->assertNotNull($job);
        $this->assertStringContainsString("/invoices/{$invoice->unique_id}/pay?token={$invoice->share_key}", $job->mailable->invoice_url);
    }

    // ── Admin endpoint guards ────────────────────────────────────────────────

    public function test_no_link_for_a_cancelled_subscription(): void
    {
        $subscription = $this->linkSubscription(['status' => 'cancelled', 'auto_renew' => false]);

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/payment-link")
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'payment_link_not_allowed');

        $this->assertCount(0, $this->paymentLinkEmails());
    }

    public function test_no_link_below_the_minimum_card_payment(): void
    {
        $subscription = $this->linkSubscription(['monthly_price' => 0.25]);

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/payment-link")
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'payment_link_not_allowed');
    }

    public function test_no_link_when_the_subscription_ends_before_the_period(): void
    {
        $subscription = $this->linkSubscription(['ends_at' => '2026-11-30']);

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/payment-link")
            ->assertUnprocessable();

        $this->assertSame(0, SeoSubscriptionCharge::count());
    }

    public function test_an_invoice_paid_in_the_meantime_settles_the_period_instead_of_sending(): void
    {
        $charge = $this->awaitingCharge(['auto_renew' => true]);
        Invoice::whereKey($charge->invoice_id)->update(['status' => 'paid', 'date_paid' => now()]);
        Bus::fake();

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . "/{$charge->seo_package_subscription_id}/payment-link")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'already_paid');

        $this->assertSame(SeoSubscriptionCharge::STATUS_SUCCEEDED, $charge->fresh()->status);
        $this->assertCount(0, $this->paymentLinkEmails());
    }

    public function test_clients_and_staff_cannot_send_payment_links(): void
    {
        $subscription = $this->linkSubscription();
        $staff        = $this->makeUserWithRole('staff');

        $this->actingAs($this->client, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/payment-link")
            ->assertForbidden();

        $this->actingAs($staff, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/payment-link")
            ->assertForbidden();

        $this->assertCount(0, $this->paymentLinkEmails());
    }

    public function test_an_unknown_subscription_returns_not_found(): void
    {
        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . '/999999/payment-link')
            ->assertNotFound();
    }

    public function test_a_manual_link_for_a_declined_period_keeps_the_decline_and_retries(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client);
        $failed       = $this->makeFailedCharge($subscription);

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/payment-link")
            ->assertOk();

        $failed->refresh();
        $this->assertSame(SeoSubscriptionCharge::STATUS_FAILED, $failed->status);
        $this->assertNotNull($failed->next_retry_at, 'Card retries keep going, the link is an extra way to pay.');
        $this->assertSame(1, $failed->payment_link_sent_count);
        $this->assertSame(SeoSubscriptionCharge::TRIGGER_AUTOMATIC, $failed->trigger, 'The charge keeps its original trigger.');
        $this->assertCount(1, $this->paymentLinkEmails());
    }

    // ── History ──────────────────────────────────────────────────────────────

    public function test_sending_and_resending_are_written_to_the_invoice_history(): void
    {
        $subscription = $this->linkSubscription(['auto_renew' => false]);
        $url          = self::ADMIN_URL . "/{$subscription->id}/payment-link";

        $this->actingAs($this->admin, 'api')->postJson($url)->assertOk();
        $this->actingAs($this->admin, 'api')->postJson($url)->assertOk();
        $this->actingAs($this->admin, 'api')->postJson($url, ['send_email' => false])->assertOk();

        $invoice_id = SeoSubscriptionCharge::firstOrFail()->invoice_id;
        $events     = InvoiceHistory::where('invoice_id', $invoice_id)
            ->whereIn('event', ['payment link sent', 'payment link resent'])
            ->orderBy('id')
            ->pluck('event')
            ->all();

        $this->assertSame(['payment link sent', 'payment link resent'], $events, 'Creating the link without email adds no entry.');
    }

    public function test_an_automatic_link_is_recorded_as_sent_by_the_system(): void
    {
        $charge = $this->awaitingCharge();

        $entry = InvoiceHistory::where('invoice_id', $charge->invoice_id)->where('event', 'payment link sent')->firstOrFail();

        $this->assertSame('system', $entry->actor_type);
        $this->assertStringContainsString('SEO subscription renewal for December 2026', $entry->description);
    }

    // ── Card removal and health ─────────────────────────────────────────────

    public function test_removing_the_card_does_not_alert_link_renewals(): void
    {
        $this->linkSubscription(['renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD_OR_LINK]);

        $this->assertSame(0, $this->billing()->handlePaymentMethodRemoved($this->client));
        $this->assertCount(0, $this->billingEmailsOf(SeoSubscriptionBillingEmail::VARIANT_PAYMENT_METHOD_MISSING));
    }

    public function test_removing_the_card_still_alerts_card_only_renewals(): void
    {
        $this->makeSubscriptionFor($this->client, ['renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD]);

        $this->assertSame(1, $this->billing()->handlePaymentMethodRemoved($this->client));
        $this->assertCount(1, $this->billingEmailsOf(SeoSubscriptionBillingEmail::VARIANT_PAYMENT_METHOD_MISSING));
    }

    public function test_awaiting_payment_severity_grows_as_the_invoice_gets_older(): void
    {
        $charge       = $this->awaitingCharge();
        $subscription = $charge->subscription;

        $health = $this->health($subscription);
        $this->assertSame(SeoSubscriptionPaymentHealthService::STATE_AWAITING_PAYMENT, $health['state']);
        $this->assertSame(SeoSubscriptionPaymentHealthService::SEVERITY_OK, $health['severity'], 'Not late on the billing day.');

        Carbon::setTestNow('2026-12-05 15:00:00');
        $health = $this->health($subscription);
        $this->assertSame(SeoSubscriptionPaymentHealthService::STATE_AWAITING_PAYMENT, $health['state']);
        $this->assertSame(SeoSubscriptionPaymentHealthService::SEVERITY_WARNING, $health['severity']);
        $this->assertSame(1, $health['overdue_periods']);
    }

    public function test_the_client_sees_the_invoice_waiting_for_payment(): void
    {
        $this->awaitingCharge();

        $response = $this->actingAs($this->client, 'api')
            ->getJson(self::CLIENT_URL)
            ->assertOk()
            ->assertJsonPath('data.payment_health.state', SeoSubscriptionPaymentHealthService::STATE_AWAITING_PAYMENT);

        $this->assertNotNull($response->json('data.payment_health.open_invoice.unique_id'));
    }

    // ── Billing command ──────────────────────────────────────────────────────

    public function test_the_billing_command_reports_the_links_sent(): void
    {
        $this->neverChargeACard();
        $this->linkSubscription();

        $this->artisan('seo-subscriptions:process-billing')
            ->expectsOutputToContain('1 payment links sent')
            ->assertSuccessful();
    }

    // ── Detail summary ───────────────────────────────────────────────────────

    public function test_the_upcoming_schedule_shows_how_each_month_is_collected(): void
    {
        $subscription = $this->linkSubscription([
            'renewal_method'    => SeoPackageSubscription::RENEWAL_METHOD_CARD_OR_LINK,
            'next_billing_date' => '2026-12-20',
        ]);

        $this->actingAs($this->admin, 'api')->getJson(self::ADMIN_URL . "/{$subscription->id}")
            ->assertOk()
            ->assertJsonPath('summary.upcoming.0.collection', 'payment_link')
            ->assertJsonPath('summary.payment_link', null);

        $this->makeCardFor($this->client);

        $this->actingAs($this->admin, 'api')->getJson(self::ADMIN_URL . "/{$subscription->id}")
            ->assertOk()
            ->assertJsonPath('summary.upcoming.0.collection', 'card');
    }

    public function test_the_summary_link_disappears_once_the_invoice_is_voided(): void
    {
        $charge = $this->awaitingCharge();
        $url    = self::ADMIN_URL . "/{$charge->seo_package_subscription_id}";

        $this->actingAs($this->admin, 'api')->getJson($url)
            ->assertOk()
            ->assertJsonPath('summary.payment_link.charge_id', $charge->id)
            ->assertJsonPath('summary.payment_link.sent_count', 1)
            ->assertJsonPath('data.charges.0.payment_link_sent_count', 1);

        Invoice::whereKey($charge->invoice_id)->update(['status' => 'void']);

        $this->actingAs($this->admin, 'api')->getJson($url)
            ->assertOk()
            ->assertJsonPath('summary.payment_link', null);
    }

    public function test_cancelling_with_void_closes_the_awaiting_invoice(): void
    {
        $charge = $this->awaitingCharge();

        $this->billing()->cancel($charge->subscription, null, true, $this->admin);

        $this->assertSame('void', Invoice::findOrFail($charge->invoice_id)->status);
        $this->assertNull($this->billing()->currentPaymentLink($charge->subscription->fresh()));
    }

    // ── Validation ───────────────────────────────────────────────────────────

    public function test_the_first_link_can_only_be_sent_when_billing_starts_today(): void
    {
        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL, $this->storePayload([
                'first_billing_date'    => '2026-12-15',
                'send_payment_link_now' => true,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('send_payment_link_now');
    }

    public function test_sending_a_link_and_charging_now_are_exclusive(): void
    {
        $this->makeCardFor($this->client);

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL, $this->storePayload([
                'send_payment_link_now' => true,
                'charge_now'            => true,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('send_payment_link_now');
    }

    public function test_an_unknown_renewal_method_is_rejected(): void
    {
        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL, $this->storePayload(['renewal_method' => 'carrier_pigeon']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('renewal_method');
    }

    public function test_the_renewal_method_defaults_to_card_and_needs_a_card(): void
    {
        $payload = $this->storePayload();
        unset($payload['renewal_method']);

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_profile_id');
    }

    public function test_turning_auto_renew_on_for_card_only_needs_a_card(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client, [
            'auto_renew'     => false,
            'renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD,
        ]);

        $this->actingAs($this->admin, 'api')
            ->patchJson(self::ADMIN_URL . "/{$subscription->id}", ['auto_renew' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('auto_renew');

        $subscription->update(['renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK]);

        $this->actingAs($this->admin, 'api')
            ->patchJson(self::ADMIN_URL . "/{$subscription->id}", ['auto_renew' => true])
            ->assertOk()
            ->assertJsonPath('data.auto_renew', true);
    }

    public function test_unrelated_edits_do_not_require_a_card(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client, ['renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD]);

        $this->actingAs($this->admin, 'api')
            ->patchJson(self::ADMIN_URL . "/{$subscription->id}", ['client_emails_enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.client_emails_enabled', false);
    }

    // ── Migration ────────────────────────────────────────────────────────────

    public function test_the_migration_moves_existing_subscriptions_to_links_and_quiet_mode(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client, [
            'renewal_method'        => SeoPackageSubscription::RENEWAL_METHOD_CARD,
            'client_emails_enabled' => true,
        ]);
        $this->makeFailedCharge($subscription);

        $migration = require database_path('migrations/2026_12_11_000001_add_payment_link_settings_to_seo_subscriptions.php');
        $migration->down();
        $migration->up();

        $subscription->refresh();
        $this->assertSame(SeoPackageSubscription::RENEWAL_METHOD_CARD_OR_LINK, $subscription->renewal_method);
        $this->assertFalse($subscription->client_emails_enabled);

        $charge = SeoSubscriptionCharge::firstOrFail();
        $this->assertSame(0, (int) $charge->payment_link_sent_count);
        $this->assertNull($charge->payment_link_sent_at);
    }
}
