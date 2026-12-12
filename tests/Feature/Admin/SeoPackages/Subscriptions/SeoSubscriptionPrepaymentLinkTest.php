<?php

namespace Tests\Feature\Admin\SeoPackages\Subscriptions;

use App\Jobs\SendEmailJob;
use App\Mail\SeoSubscriptionPaymentLinkEmail;
use App\Models\Invoice;
use App\Models\SeoPackageSubscription;
use App\Models\SeoSubscriptionCharge;
use App\Services\SeoSubscriptionBillingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Mockery\MockInterface;
use Tests\Support\SeoSubscriptions\PaymentHealthTestCase;

/**
 * Payment links that bill several months ahead.
 *
 * Some clients prefer to pay up to three months in advance. The admin can
 * send a payment link at any time for one to three upcoming months: they all
 * go on one invoice, one line per month, and every month is marked paid when
 * the client pays that invoice.
 */
class SeoSubscriptionPrepaymentLinkTest extends PaymentHealthTestCase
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

    private function neverChargeACard(): void
    {
        $this->mockStripe(fn (MockInterface $mock) => $mock->shouldNotReceive('chargeSavedCardOffSession'));
    }

    private function sendLink(SeoPackageSubscription $subscription, array $payload = [])
    {
        return $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/payment-link", $payload);
    }

    public function test_one_invoice_bills_three_months_ahead_with_one_line_per_month(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, ['auto_renew' => false]);

        $this->sendLink($subscription, ['months' => 3])
            ->assertOk()
            ->assertJsonPath('summary.payment_link.months', 3)
            ->assertJsonPath('summary.payment_link.period_label', 'December 2026 to February 2027')
            ->assertJsonPath('summary.payment_link.amount', 6000);

        $charges = SeoSubscriptionCharge::orderBy('period_start')->get();
        $this->assertCount(3, $charges);
        $this->assertSame(['2026-12-01', '2027-01-01', '2027-02-01'], $charges->map(fn ($c) => $c->period_start->toDateString())->all());
        $this->assertCount(1, $charges->pluck('invoice_id')->unique(), 'Every month is on the same invoice.');
        $this->assertTrue($charges->every(fn ($c) => $c->status === SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT));

        $invoice = Invoice::findOrFail($charges->first()->invoice_id);
        $this->assertSame(6000.0, (float) $invoice->total_amount);
        $this->assertSame(3, $invoice->lineItems()->count());
        $this->assertSame(
            ['December - SEO Services', 'January - SEO Services', 'February - SEO Services'],
            $invoice->lineItems()->orderBy('id')->pluck('item_name')->all(),
        );

        $emails = $this->paymentLinkEmails();
        $this->assertCount(1, $emails, 'The client gets one email for all three months.');
        $mail = $emails->first()->mailable;
        $this->assertSame(3, $mail->months);
        $this->assertSame('$6,000.00', $mail->amount);
        $this->assertSame('3 months - SEO Services', $mail->item_name);
    }

    public function test_paying_the_invoice_marks_every_month_paid_and_moves_the_schedule_past_them(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client);
        $this->sendLink($subscription, ['months' => 3])->assertOk();

        $invoice = Invoice::findOrFail(SeoSubscriptionCharge::firstOrFail()->invoice_id);
        $invoice->update(['status' => 'paid', 'date_paid' => now()]);
        $this->billing()->handleInvoicePaid($invoice);

        $this->assertSame(3, SeoSubscriptionCharge::where('status', SeoSubscriptionCharge::STATUS_SUCCEEDED)->count());
        $this->assertSame('2027-03-01', $subscription->fresh()->next_billing_date->toDateString());
    }

    public function test_a_missed_paid_event_is_picked_up_by_the_billing_run_for_every_month(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client);
        $this->sendLink($subscription, ['months' => 2])->assertOk();

        Invoice::whereKey(SeoSubscriptionCharge::firstOrFail()->invoice_id)->update(['status' => 'paid', 'date_paid' => now()]);
        $this->runBilling();

        $this->assertSame(2, SeoSubscriptionCharge::where('status', SeoSubscriptionCharge::STATUS_SUCCEEDED)->count());
        $this->assertSame('2027-02-01', $subscription->fresh()->next_billing_date->toDateString());
    }

    public function test_renewals_wait_for_the_prepayment_instead_of_charging_the_card(): void
    {
        $this->makeCardFor($this->client);
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, ['renewal_method' => SeoPackageSubscription::RENEWAL_METHOD_CARD]);

        $this->sendLink($subscription, ['months' => 2])->assertOk();
        $this->runBilling();

        $this->assertSame(2, SeoSubscriptionCharge::where('status', SeoSubscriptionCharge::STATUS_AWAITING_PAYMENT)->count());
        $this->assertCount(1, $this->paymentLinkEmails(), 'The billing run does not send another link.');
    }

    public function test_sending_the_same_months_again_is_a_reminder_on_the_same_invoice(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, ['auto_renew' => false]);

        $this->sendLink($subscription, ['months' => 2])->assertOk();
        $invoice_id = SeoSubscriptionCharge::firstOrFail()->invoice_id;

        $this->sendLink($subscription, ['months' => 2])->assertOk();

        $this->assertSame(1, Invoice::count());
        $this->assertSame([$invoice_id], SeoSubscriptionCharge::pluck('invoice_id')->unique()->values()->all());
        $this->assertTrue($this->paymentLinkEmails()->last()->mailable->is_reminder);
    }

    public function test_changing_the_number_of_months_voids_the_open_invoice_and_issues_a_new_one(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, ['auto_renew' => false]);

        $this->sendLink($subscription)->assertOk();
        $single = Invoice::firstOrFail();

        $this->sendLink($subscription, ['months' => 3])->assertOk();

        $single->refresh();
        $this->assertSame('void', $single->status);
        $this->assertFalse((bool) $single->sharing_enabled, 'The old pay link stops working.');

        $charges = SeoSubscriptionCharge::orderBy('period_start')->get();
        $this->assertCount(3, $charges);
        $this->assertCount(1, $charges->pluck('invoice_id')->unique());
        $this->assertNotEquals($single->id, $charges->first()->invoice_id);
        $this->assertFalse($this->paymentLinkEmails()->last()->mailable->is_reminder, 'A new invoice is not a reminder.');
    }

    public function test_charging_one_month_by_card_voids_the_shared_invoice_and_frees_the_other_months(): void
    {
        $card = $this->makeCardFor($this->client);
        $this->approveEveryCharge();
        $subscription = $this->makeSubscriptionFor($this->client, ['auto_renew' => false]);

        $this->sendLink($subscription, ['months' => 3])->assertOk();
        $shared = Invoice::firstOrFail();

        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL . "/{$subscription->id}/charge", ['payment_profile_id' => $card->id])
            ->assertOk();

        $this->assertSame('void', $shared->fresh()->status);

        $charges = SeoSubscriptionCharge::orderBy('period_start')->get();
        $this->assertSame(SeoSubscriptionCharge::STATUS_SUCCEEDED, $charges[0]->status);
        $this->assertNotEquals($shared->id, $charges[0]->invoice_id, 'December got its own invoice.');
        $this->assertSame(2000.0, (float) Invoice::findOrFail($charges[0]->invoice_id)->total_amount);

        foreach ([$charges[1], $charges[2]] as $later) {
            $this->assertSame(SeoSubscriptionCharge::STATUS_PENDING, $later->status);
            $this->assertNull($later->invoice_id);
        }

        $this->assertSame('2027-01-01', $subscription->fresh()->next_billing_date->toDateString());
    }

    public function test_months_already_paid_cannot_be_billed_ahead_again(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, ['auto_renew' => false]);

        SeoSubscriptionCharge::create([
            'seo_package_subscription_id' => $subscription->id,
            'user_id'                     => $this->client->id,
            'period_start'                => '2027-01-01',
            'period_end'                  => '2027-01-31',
            'amount'                      => 2000,
            'status'                      => SeoSubscriptionCharge::STATUS_SUCCEEDED,
            'trigger'                     => SeoSubscriptionCharge::TRIGGER_EXTERNAL,
            'paid_at'                     => now(),
        ]);

        $this->sendLink($subscription, ['months' => 3])
            ->assertStatus(409)
            ->assertJsonPath('message', 'January 2027 is already paid. Choose fewer months to bill ahead.');

        $this->assertSame(0, Invoice::count());
        $this->assertCount(0, $this->paymentLinkEmails());
    }

    public function test_a_subscription_that_ends_soon_cannot_bill_past_its_end_date(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, ['ends_at' => '2027-01-15']);

        $this->sendLink($subscription, ['months' => 3])
            ->assertStatus(422)
            ->assertJsonPath('message', 'This subscription ends on Jan 15, 2027, so only 2 months can be billed ahead.');
    }

    public function test_months_must_be_between_one_and_three(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client);

        $this->sendLink($subscription, ['months' => 4])->assertStatus(422)->assertJsonValidationErrors('months');
        $this->sendLink($subscription, ['months' => 0])->assertStatus(422)->assertJsonValidationErrors('months');
    }

    public function test_payment_link_emails_are_sent_even_when_client_emails_are_off(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, ['client_emails_enabled' => false]);

        $this->sendLink($subscription, ['months' => 2])->assertOk();

        $this->assertCount(1, $this->paymentLinkEmails());
    }

    public function test_the_detail_lists_each_invoice_once_with_the_months_it_covers(): void
    {
        $this->neverChargeACard();
        $subscription = $this->makeSubscriptionFor($this->client, ['auto_renew' => false]);
        $this->sendLink($subscription, ['months' => 3])->assertOk();

        $this->actingAs($this->admin, 'api')
            ->getJson(self::ADMIN_URL . "/{$subscription->id}")
            ->assertOk()
            ->assertJsonCount(1, 'summary.invoices')
            ->assertJsonPath('summary.invoices.0.months', 3)
            ->assertJsonPath('summary.invoices.0.status', 'unpaid')
            ->assertJsonPath('summary.invoices.0.period_label', 'December 2026 to February 2027')
            ->assertJsonPath('summary.max_payment_link_months', 3);
    }
}
