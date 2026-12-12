<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The monthly SEO subscription invoice with a secure payment link. Sent when
 * a period is collected by payment link instead of the card on file: the
 * client opens the link and pays with any card, no login or saved card
 * needed. Sending it again for the same period is a friendly reminder.
 * With months above 1 the invoice bills several months ahead at once.
 */
class SeoSubscriptionPaymentLinkEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $client_first_name,
        public string $client_email,
        public string $plan_name,
        public string $amount,
        public string $period_label,
        public string $period_range,
        public string $item_name,
        public string $invoice_number,
        public string $issued_date,
        public string $due_date,
        public string $payment_url,
        public string $support_url,
        public bool $is_reminder = false,
        public int $months = 1,
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        $app_name = config('app.name');

        $subject = $this->is_reminder
            ? "Reminder: your {$this->period_label} SEO invoice of {$this->amount} is ready to pay | {$app_name}"
            : "Your {$this->period_label} SEO invoice is ready, {$this->amount} | {$app_name}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.seo-subscription-payment-link',
        );
    }
}
