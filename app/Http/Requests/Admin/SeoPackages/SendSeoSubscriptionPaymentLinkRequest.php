<?php

namespace App\Http\Requests\Admin\SeoPackages;

use App\Services\SeoSubscriptionBillingService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/admin/seo-packages/subscriptions/{id}/payment-link
 *
 * send_email true (default) emails the invoice payment link to the client.
 * false only creates the link, so the admin can copy it and share it another
 * way without the client getting an email.
 *
 * months (1 by default, up to MAX_PAYMENT_LINK_MONTHS) bills that many
 * upcoming months on one invoice, so a client can pay ahead.
 */
class SendSeoSubscriptionPaymentLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'send_email' => ['sometimes', 'boolean'],
            'months'     => ['sometimes', 'integer', 'min:1', 'max:' . SeoSubscriptionBillingService::MAX_PAYMENT_LINK_MONTHS],
        ];
    }

    public function messages(): array
    {
        return [
            'months.max' => 'A payment link can cover up to ' . SeoSubscriptionBillingService::MAX_PAYMENT_LINK_MONTHS . ' months.',
            'months.min' => 'A payment link must cover at least one month.',
        ];
    }
}
