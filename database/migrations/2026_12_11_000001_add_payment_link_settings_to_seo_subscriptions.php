<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoice payment links and quiet subscriptions.
 *
 * - renewal_method: how each monthly period is collected.
 *     card                  charge the card on file (the original behavior).
 *     card_or_payment_link  charge the card on file, or email the client an
 *                           invoice payment link when there is no valid card.
 *     payment_link          never charge a card, always email the invoice
 *                           payment link so the client pays with any card.
 * - client_emails_enabled: receipts, renewal reminders and payment failed
 *   notices for the client. Payment link emails are always sent, because
 *   that email is how the client pays.
 * - Charges remember when the payment link was emailed and how many times,
 *   and a period waiting on a link uses the new "awaiting_payment" status.
 *
 * The column defaults keep the original behavior for rows created in code.
 * Subscriptions that already exist stop emailing clients and fall back to a
 * payment link when the client has no card, as requested by the team.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seo_package_subscriptions', function (Blueprint $table) {
            $table->string('renewal_method', 30)->default('card')->after('auto_renew');
            $table->boolean('client_emails_enabled')->default(true)->after('reminder_days_before');
        });

        Schema::table('seo_subscription_charges', function (Blueprint $table) {
            $table->timestamp('payment_link_sent_at')->nullable()->after('paid_at');
            $table->unsignedSmallInteger('payment_link_sent_count')->default(0)->after('payment_link_sent_at');
        });

        DB::table('seo_package_subscriptions')->update([
            'renewal_method'        => 'card_or_payment_link',
            'client_emails_enabled' => false,
        ]);
    }

    public function down(): void
    {
        Schema::table('seo_subscription_charges', function (Blueprint $table) {
            $table->dropColumn(['payment_link_sent_at', 'payment_link_sent_count']);
        });

        Schema::table('seo_package_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['renewal_method', 'client_emails_enabled']);
        });
    }
};
