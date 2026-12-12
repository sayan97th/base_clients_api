<?php

namespace Tests\Feature\Admin\SeoPackages\Subscriptions;

use App\Jobs\SendEmailJob;
use App\Mail\SeoSubscriptionBillingEmail;
use App\Mail\SeoSubscriptionPaymentLinkEmail;
use App\Models\Invoice;
use App\Models\Notification;
use App\Models\SeoPackageSubscription;
use App\Models\SeoSubscriptionCharge;
use App\Services\SeoSubscriptionPaymentHealthService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Tests\Support\SeoSubscriptions\PaymentHealthTestCase;

/**
 * Invoice payment links and quiet subscriptions.
 *
 * Most clients have no card on file, so a renewal can email the client the
 * period invoice with a secure link to pay it with any card, instead of
 * charging a saved card. Subscriptions can also be quiet: no receipts,
 * reminders or payment notices for the client. Payment link emails are
 * always sent, because they are how the client pays.
 */
class SeoSubscriptionPaymentLinkTest extends PaymentHealthTestCase
{
    private function paymentLinkEmails(): Collection
    {
        return Bus::dispatched(SendEmailJob::class, fn (SendEmailJob $job) =>
            $job->mailable instanceof SeoSubscriptionPaymentLinkEmail
        );
    }

    private function clientBillingEmails(): Collection
    {
        return Bus::dispatched(SendEmailJob::class, fn (SendEmailJob $job) =>
            $job->mailable instanceof SeoSubscriptionBillingEmail
        );
    }

    private function neverChargeACard(): void
    {
        $this->mockStripe(fn (MockInterface $mock) => $mock->shouldNotReceive('chargeSavedCardOffSession'));
    }

    // ── Automatic renewals by payment link ───────────────────────────────────

    public function test_a_payment_link_renewal_emails_the_invoice_link_instead_of_charging_a_card(): void
    {
        $this->makeCardFor($this->client);
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, [
            'renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
        ]);

        $this->runBilling();

        $charge  = SeoSubscriptionCharge::firstOrFail();
        $invoice = Invoice::findOrFail($charge->invoice_id);

        $this->assertSame(SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT, $charge->status);
        $this->assertSame(0, $charge->attempt_count, 'No card was tried.');
        $this->assertSame(1, $charge->payment_link_sent_count);
        $this->assertNotNull($charge->payment_link_sent_at);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertTrue($invoice->sharing_enabled);
        $this->assertNotEmpty($invoice->share_key);

        $emails = $this->paymentLinkEmails();
        $this->assertCount(1, $emails);

        $mail = $emails->first()->mailable;
        $this->assertSame($this->client->email, $emails->first()->recipient_email);
        $this->assertStringContainsString("/invoices/{$invoice->unique_id}/pay?token={$invoice->share_key}", $mail->payment_url);
        $this->assertSame('$2,000.00', $mail->amount);
        $this->assertSame('December 2026', $mail->period_label);
        $this->assertFalse($mail->is_reminder);

        // The schedule waits for the payment, nothing is marked paid yet.
        $this->assertSame('2026-12-01', $subscription->fresh()->next_billing_date->toDateString());
        $this->assertSame(SeoSubscriptionPaymentHealthService::STATE_AWAITING_PAYMENT, $this->health($subscription)['state']);
        $this->assertSame(1, $this->health($subscription)['payment_link']['sent_count']);

        $notification = Notification::where('user_id', $this->admin->id)->firstOrFail();
        $this->assertStringContainsString('payment link was emailed', $notification->message);
    }

    public function test_the_next_billing_run_does_not_send_the_link_again(): void
    {
        $this->neverChargeACard();
        $this->makeSubscriptionFor($this->client, [
            'renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
        ]);

        $this->runBilling();
        $this->runBilling();

        $this->assertCount(1, $this->paymentLinkEmails());
        $this->assertSame(1, SeoSubscriptionCharge::firstOrFail()->payment_link_sent_count);
    }

    public function test_card_or_link_sends_the_link_when_the_client_has_no_card(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, [
            'renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD_OR_LINK,
        ]);

        $this->runBilling();

        $this->assertCount(1, $this->paymentLinkEmails());
        $this->assertSame(SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT, SeoSubscriptionCharge::firstOrFail()->status);
        $this->assertSame('current', $subscription->fresh()->payment_status, 'Sending a link is not a failed payment.');
    }

    public function test_card_or_link_charges_the_card_when_there_is_one(): void
    {
        $this->makeCardFor($this->client);
        $this->approveEveryCharge();
        $subscription = $this->makeSubscriptionFor($this->client, [
            'renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD_OR_LINK,
        ]);

        $this->runBilling();

        $this->assertCount(0, $this->paymentLinkEmails());
        $this->assertSame(SeoSubscriptionCharge::STATUS_SUCCEEDED, SeoSubscriptionCharge::firstOrFail()->status);
        $this->assertSame('2027-01-01', $subscription->fresh()->next_billing_date->toDateString());
    }

    public function test_card_or_link_sends_the_link_when_the_card_is_declined_for_good(): void
    {
        $this->makeCardFor($this->client);
        $this->declineEveryCharge('expired_card', 'Your card has expired.');
        $this->makeSubscriptionFor($this->client, [
            'renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD_OR_LINK,
        ]);

        $this->runBilling();

        $charge = SeoSubscriptionCharge::firstOrFail();
        $this->assertSame(SeoSubscriptionCharge::STATUS_FAILED, $charge->status, 'The decline stays visible.');
        $this->assertNotNull($charge->payment_link_sent_at);
        $this->assertCount(1, $this->paymentLinkEmails());
        $this->assertSame(0, $this->clientEmailsOf(SeoSubscriptionBillingEmail::VARIANT_PAYMENT_FAILED), 'The link email replaces the failure notice.');
    }

    public function test_card_only_renewals_still_fail_without_a_card(): void
    {
        $this->neverChargeACard();
        $this->makeSubscriptionFor($this->client, [
            'renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD,
        ]);

        $this->runBilling();

        $this->assertCount(0, $this->paymentLinkEmails());
        $this->assertSame('no_payment_method', SeoSubscriptionCharge::firstOrFail()->failure_code);
    }

    public function test_a_missing_card_is_not_a_problem_when_a_link_is_sent_instead(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client, [
            'renewal_method'    => SeoPackageSubscription::RENEWAL_METHOD_CARD_OR_LINK,
            'next_billing_date' => '2026-12-20',
        ]);

        $this->assertSame(SeoSubscriptionPaymentHealthService::STATE_HEALTHY, $this->health($subscription)['state']);

        $subscription->update(['renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD]);

        $this->assertSame(SeoSubscriptionPaymentHealthService::STATE_NO_PAYMENT_METHOD, $this->health($subscription)['state']);
    }

    // ── Paying the invoice ───────────────────────────────────────────────────

    public function test_paying_the_invoice_settles_the_period_right_away(): void
    {
        // Let the invoice "updated" model event through to the billing service.
        Event::fakeExcept(['eloquent.updated: ' . Invoice::class]);

        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, [
            'renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
        ]);

        $this->runBilling();

        $charge = SeoSubscriptionCharge::firstOrFail();
        Invoice::findOrFail($charge->invoice_id)->update(['status' => 'paid', 'date_paid' => now()]);

        $charge->refresh();
        $this->assertSame(SeoSubscriptionCharge::STATUS_SUCCEEDED, $charge->status);
        $this->assertSame(SeoSubscriptionCharge::TRIGGER_EXTERNAL, $charge->trigger, 'Listed as paid by the client.');
        $this->assertSame('2027-01-01', $subscription->fresh()->next_billing_date->toDateString());
        $this->assertSame(SeoSubscriptionPaymentHealthService::STATE_HEALTHY, $this->health($subscription)['state']);

        $this->assertTrue(
            Notification::where('user_id', $this->admin->id)->where('message', 'like', '%paid the December 2026 SEO subscription invoice%')->exists()
        );
    }

    // ── Quiet subscriptions ──────────────────────────────────────────────────

    public function test_a_quiet_subscription_sends_no_receipt_to_the_client(): void
    {
        $this->makeCardFor($this->client);
        $this->approveEveryCharge();
        $this->makeSubscriptionFor($this->client, ['client_emails_enabled' => false]);

        $this->runBilling();

        $this->assertSame(SeoSubscriptionCharge::STATUS_SUCCEEDED, SeoSubscriptionCharge::firstOrFail()->status);
        $this->assertCount(0, $this->clientBillingEmails());
    }

    public function test_a_quiet_subscription_sends_no_failure_notice_but_admins_are_still_told(): void
    {
        $this->makeCardFor($this->client);
        $this->declineEveryCharge();
        $this->makeSubscriptionFor($this->client, ['client_emails_enabled' => false]);

        $this->runBilling();

        $this->assertCount(0, $this->clientBillingEmails());
        $this->assertTrue(Notification::where('user_id', $this->admin->id)->exists());
    }

    public function test_a_quiet_subscription_sends_no_renewal_reminder(): void
    {
        $this->makeCardFor($this->client);
        $this->makeSubscriptionFor($this->client, [
            'client_emails_enabled' => false,
            'next_billing_date'     => '2026-12-03',
            'reminder_days_before'  => 3,
        ]);

        $this->runBilling(['--reminders-only' => true]);

        $this->assertSame(0, $this->clientEmailsOf(SeoSubscriptionBillingEmail::VARIANT_RENEWAL_REMINDER));
    }

    public function test_a_quiet_subscription_still_emails_the_payment_link(): void
    {
        $this->neverChargeACard();
        $this->makeSubscriptionFor($this->client, [
            'client_emails_enabled' => false,
            'renewal_method'        => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
        ]);

        $this->runBilling();

        $this->assertCount(1, $this->paymentLinkEmails());
        $this->assertCount(0, $this->clientBillingEmails());
    }

    public function test_the_reminder_explains_the_invoice_arrives_by_email_for_link_renewals(): void
    {
        $this->makeSubscriptionFor($this->client, [
            'renewal_method'       => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
            'next_billing_date'    => '2026-12-03',
            'reminder_days_before' => 3,
        ]);

        $this->runBilling(['--reminders-only' => true]);

        $job = Bus::dispatched(SendEmailJob::class, fn (SendEmailJob $job) =>
            $job->mailable instanceof SeoSubscriptionBillingEmail
        )->first();

        $this->assertNotNull($job);
        $this->assertSame('payment_link', $job->mailable->payment_mode);
        $this->assertStringContainsString('secure link to pay it online', $job->mailable->render());
    }

    // ── Admin API ────────────────────────────────────────────────────────────

    public function test_an_admin_can_send_the_payment_link_and_resend_it_as_a_reminder(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client, ['auto_renew' => false]);
        $url          = self::ADMIN_URL . "/{$subscription->id}/payment-link";

        $this->actingAs($this->admin, 'api')->postJson($url)
            ->assertOk()
            ->assertJsonPath('message', "Payment link for December 2026 sent to {$this->client->email}.")
            ->assertJsonPath('summary.payment_link.sent_count', 1);

        $this->actingAs($this->admin, 'api')->postJson($url)
            ->assertOk()
            ->assertJsonPath('summary.payment_link.sent_count', 2);

        $emails = $this->paymentLinkEmails();
        $this->assertCount(2, $emails);
        $this->assertFalse($emails->first()->mailable->is_reminder);
        $this->assertTrue($emails->last()->mailable->is_reminder);
        $this->assertSame(1, Invoice::count(), 'The same invoice is reused.');
    }

    public function test_an_admin_can_create_the_link_without_emailing_the_client(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client, ['auto_renew' => false]);

        $response = $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/payment-link", ['send_email' => false])
            ->assertOk()
            ->assertJsonPath('data.charges.0.status', SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT)
            ->assertJsonPath('summary.payment_link.sent_count', 0);

        $this->assertStringContainsString('/pay?token=', $response->json('summary.payment_link.url'));
        $this->assertCount(0, $this->paymentLinkEmails());
    }

    public function test_no_link_is_sent_for_a_month_that_is_already_paid(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client);
        $this->makeFailedCharge($subscription, [
            'period_start'  => '2026-12-01',
            'status'        => SeoSubscriptionCharge::STATUS_SUCCEEDED,
            'next_retry_at' => null,
        ]);

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/payment-link")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'already_paid');

        $this->assertCount(0, $this->paymentLinkEmails());
    }

    public function test_auto_renew_by_payment_link_does_not_need_a_card_on_file(): void
    {
        $payload = [
            'user_id'               => $this->client->id,
            'pricing_type'          => 'custom',
            'custom_price'          => 1500,
            'starts_at'             => '2026-12-01',
            'first_billing_date'    => '2026-12-01',
            'timezone'              => 'America/Denver',
            'auto_renew'            => true,
            'renewal_method'        => SeoPackageSubscription::RENEWAL_METHOD_CARD_OR_LINK,
            'client_emails_enabled' => false,
        ];

        $this->actingAs($this->admin, 'api')->postJson(self::ADMIN_URL, $payload)
            ->assertCreated()
            ->assertJsonPath('data.renewal_method', SeoPackageSubscription::RENEWAL_METHOD_CARD_OR_LINK)
            ->assertJsonPath('data.client_emails_enabled', false);

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL, ['renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD] + $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_profile_id');
    }

    public function test_activating_quietly_sends_nothing_to_the_client(): void
    {
        $this->makeCardFor($this->client);
        $this->approveEveryCharge();

        $this->actingAs($this->admin, 'api')->postJson(self::ADMIN_URL, [
            'user_id'               => $this->client->id,
            'pricing_type'          => 'custom',
            'custom_price'          => 1500,
            'starts_at'             => '2026-12-01',
            'first_billing_date'    => '2026-12-01',
            'timezone'              => 'America/Denver',
            'auto_renew'            => true,
            'renewal_method'        => SeoPackageSubscription::RENEWAL_METHOD_CARD,
            'client_emails_enabled' => false,
            'charge_now'            => true,
        ])->assertCreated()->assertJsonPath('charge_result.success', true);

        $this->assertCount(0, $this->clientBillingEmails());
        $this->assertCount(0, $this->paymentLinkEmails());
    }

    public function test_the_first_payment_link_can_be_sent_on_activation(): void
    {
        $this->actingAs($this->admin, 'api')->postJson(self::ADMIN_URL, [
            'user_id'               => $this->client->id,
            'pricing_type'          => 'custom',
            'custom_price'          => 1500,
            'starts_at'             => '2026-12-01',
            'first_billing_date'    => '2026-12-01',
            'timezone'              => 'America/Denver',
            'auto_renew'            => true,
            'renewal_method'        => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
            'client_emails_enabled' => false,
            'send_payment_link_now' => true,
        ])->assertCreated()
            ->assertJsonPath('charge_result.success', true)
            ->assertJsonPath('charge_result.payment_link', true);

        $this->assertCount(1, $this->paymentLinkEmails());
    }

    public function test_quiet_mode_and_renewal_method_can_be_changed_later(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client);

        $this->actingAs($this->admin, 'api')
            ->patchJson(self::ADMIN_URL . "/{$subscription->id}", [
                'client_emails_enabled' => false,
                'renewal_method'        => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
            ])
            ->assertOk()
            ->assertJsonPath('data.client_emails_enabled', false)
            ->assertJsonPath('data.renewal_method', SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK);

        // Back to card only, but this client has no card.
        $this->actingAs($this->admin, 'api')
            ->patchJson(self::ADMIN_URL . "/{$subscription->id}", ['renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('renewal_method');
    }

    // ── Email ────────────────────────────────────────────────────────────────

    public function test_the_payment_link_email_renders_the_invoice_and_the_link(): void
    {
        $mail = new SeoSubscriptionPaymentLinkEmail(
            client_first_name: 'Cathleen',
            client_email:      'cathleen@example.com',
            plan_name:         'Custom SEO Package',
            amount:            '$2,000.00',
            period_label:      'December 2026',
            period_range:      'Dec 1, 2026 to Dec 31, 2026',
            item_name:         'December - SEO Services',
            invoice_number:    '1042',
            issued_date:       'Dec 1, 2026',
            due_date:          'Dec 1, 2026',
            payment_url:       'https://portal.test/invoices/ABC/pay?token=secret',
            support_url:       'https://portal.test/support',
        );

        $html = $mail->render();

        $this->assertStringContainsString('Your December 2026 SEO invoice is ready', $mail->envelope()->subject);
        $this->assertStringContainsString('https://portal.test/invoices/ABC/pay?token=secret', $html);
        $this->assertStringContainsString('Pay $2,000.00 securely', $html);
        $this->assertStringContainsString('December - SEO Services', $html);
        $this->assertStringContainsString('Invoice #1042', $html);
        $this->assertStringNotContainsString('—', $html);

        $mail->is_reminder = true;
        $this->assertStringStartsWith('Reminder:', $mail->envelope()->subject);
    }
}
