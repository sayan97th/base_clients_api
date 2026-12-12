<?php

namespace Tests\Feature\Admin\SeoPackages\Subscriptions;

use App\Jobs\SendEmailJob;
use App\Models\Notification;
use App\Models\SeoPackageSubscription;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Tests\Support\SeoSubscriptions\PaymentHealthTestCase;

/**
 * Admins manage SEO subscriptions for their clients. Activating or
 * cancelling one is an internal step: the client gets no email and no
 * notification about it. Only billing itself (a payment link, a receipt
 * when client emails are on) ever reaches the client.
 */
class SeoSubscriptionQuietLifecycleTest extends PaymentHealthTestCase
{
    private function assertClientWasNotContacted(): void
    {
        Bus::assertNotDispatched(SendEmailJob::class);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        $this->assertSame(0, Notification::where('user_id', $this->client->id)->count());
    }

    public function test_activating_a_subscription_does_not_email_or_notify_the_client(): void
    {
        $this->actingAs($this->admin, 'api')
            ->postJson(self::ADMIN_URL, [
                'user_id'               => $this->client->id,
                'pricing_type'          => 'custom',
                'custom_price'          => 1500,
                'starts_at'             => '2026-12-05',
                'first_billing_date'    => '2026-12-05',
                'timezone'              => 'America/Denver',
                'auto_renew'            => true,
                'renewal_method'        => SeoPackageSubscription::RENEWAL_METHOD_PAYMENT_LINK,
                'client_emails_enabled' => true,
            ])
            ->assertCreated();

        $this->assertClientWasNotContacted();
    }

    public function test_cancelling_a_subscription_does_not_email_or_notify_the_client(): void
    {
        $subscription = $this->makeSubscriptionFor($this->client, ['client_emails_enabled' => true]);

        $this->actingAs($this->admin, 'api')
            ->patchJson(self::ADMIN_URL . "/{$subscription->id}/cancel")
            ->assertOk();

        $this->assertSame('cancelled', $subscription->fresh()->status);
        $this->assertClientWasNotContacted();
    }
}
