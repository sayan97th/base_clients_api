<?php

namespace App\Http\Requests\Admin\SeoPackages;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/admin/seo-packages/subscriptions/{id}/payment-link
 *
 * send_email true (default) emails the invoice payment link to the client.
 * false only creates the link, so the admin can copy it and share it another
 * way without the client getting an email.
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
        ];
    }
}
