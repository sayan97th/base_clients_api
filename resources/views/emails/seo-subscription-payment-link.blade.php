<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <meta name="color-scheme" content="light only">
    <meta name="supported-color-schemes" content="light only">
    <title>Your SEO invoice | {{ config('app.name') }}</title>
    <!--[if mso]>
    <noscript>
        <xml>
            <o:OfficeDocumentSettings>
                <o:PixelsPerInch>96</o:PixelsPerInch>
            </o:OfficeDocumentSettings>
        </xml>
    </noscript>
    <![endif]-->
    <style>
        /* Tablets and small laptops */
        @media only screen and (max-width: 640px) {
            .pl-wrapper { padding: 16px 10px 28px !important; }
            .pl-container { width: 100% !important; }
        }

        /* Phones: most clients open this on an iPhone or a Galaxy */
        @media only screen and (max-width: 480px) {
            .pl-hero { padding: 30px 20px 92px !important; }
            .pl-hero-title { font-size: 24px !important; line-height: 30px !important; }
            .pl-hero-text { font-size: 14px !important; line-height: 21px !important; }
            .pl-body { padding: 0 16px 24px !important; }
            .pl-invoice { margin-top: -70px !important; }
            .pl-invoice-inner { padding: 22px 18px !important; }
            .pl-amount { font-size: 38px !important; line-height: 42px !important; }
            .pl-stack { display: block !important; width: 100% !important; text-align: left !important; }
            .pl-stack-gap { padding-bottom: 10px !important; }
            .pl-meta-cell { display: block !important; width: 100% !important; padding: 0 0 12px !important; text-align: left !important; }
            .pl-line-amount { padding-top: 4px !important; }
            .pl-button { display: block !important; width: 100% !important; box-sizing: border-box !important; padding: 17px 14px !important; font-size: 17px !important; }
            .pl-steps-cell { display: block !important; width: 100% !important; padding: 0 0 12px !important; }
            .pl-trust { padding: 14px !important; }
            .pl-hide-mobile { display: none !important; max-height: 0 !important; overflow: hidden !important; }
        }

        a[x-apple-data-detectors] { color: inherit !important; text-decoration: none !important; font-size: inherit !important; font-family: inherit !important; font-weight: inherit !important; line-height: inherit !important; }
        u + #body a { color: inherit; text-decoration: none; font-size: inherit; font-family: inherit; font-weight: inherit; line-height: inherit; }
        #MessageViewBody a { color: inherit; text-decoration: none; font-size: inherit; font-family: inherit; font-weight: inherit; line-height: inherit; }
    </style>
</head>

<body id="body" style="margin:0;padding:0;width:100%;background-color:#f6f1f8;font-family:proxima-nova,'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:15px;line-height:24px;color:#374151;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">

    @php
        $brand_color  = '#ec3c89';
        $brand_dark   = '#be185d';
        $brand_soft   = '#fdf2f8';
        $violet       = '#7c3aed';
        $app_name     = config('app.name');
        $first_name   = trim((string) $client_first_name);
        $greeting     = 'Hi' . ($first_name !== '' ? ' ' . $first_name : '') . ',';

        $chip    = $is_reminder ? '&#128276;&nbsp; Friendly reminder' : '&#129534;&nbsp; New invoice';
        $title   = $is_reminder ? 'Your invoice is still waiting' : 'Your ' . $period_label . ' invoice is ready';
        $months_count = (int) ($months ?? 1);
        $lead    = $is_reminder
            ? 'Just a quick nudge, the invoice for your SEO subscription is still open. You can pay it in about a minute.'
            : ($months_count > 1
                ? 'Here is the invoice to pay ' . $months_count . ' months of your SEO subscription in advance. Pay it securely online in about a minute.'
                : 'Here is the invoice for this month of your SEO subscription. Pay it securely online in about a minute.');
        $preview = $is_reminder
            ? 'Reminder: your ' . $amount . ' invoice for ' . $period_label . ' is still open. Pay it securely online in a minute.'
            : 'Your ' . $plan_name . ' invoice for ' . $period_label . ' is ready: ' . $amount . '. Pay it securely online, no login needed.';
    @endphp

    {{-- Inbox preview text --}}
    <div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:#f6f1f8;">
        {{ $preview }}
        &#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f6f1f8" style="background-color:#f6f1f8;">
        <tr>
            <td align="center" class="pl-wrapper" style="padding:32px 16px 40px;">

                <!--[if mso]><table role="presentation" width="580" cellpadding="0" cellspacing="0" border="0" align="center"><tr><td><![endif]-->
                <table role="presentation" class="pl-container" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:580px;margin:0 auto;">

                    {{-- Logo --}}
                    <tr>
                        <td align="center" style="padding:0 0 20px;">
                            <a href="{{ $payment_url }}" target="_blank" style="text-decoration:none;">
                                <img src="{{ config('app.logo_url', config('app.url') . '/images/base-logo.png') }}"
                                    alt="{{ $app_name }}" width="140"
                                    style="display:block;width:140px;max-width:140px;height:auto;border:0;outline:none;text-decoration:none;">
                            </a>
                        </td>
                    </tr>

                    {{-- Main card --}}
                    <tr>
                        <td bgcolor="#ffffff" style="background-color:#ffffff;border-radius:24px;overflow:hidden;box-shadow:0 12px 32px rgba(124,58,237,0.10);">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">

                                {{-- Hero --}}
                                <tr>
                                    <td class="pl-hero" align="center" bgcolor="{{ $brand_color }}"
                                        style="background-color:{{ $brand_color }};background-image:linear-gradient(135deg,{{ $brand_color }} 0%,{{ $violet }} 100%);padding:36px 36px 104px;border-radius:24px 24px 0 0;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center">
                                            <tr>
                                                <td style="background-color:rgba(255,255,255,0.18);border:1px solid rgba(255,255,255,0.28);border-radius:999px;padding:6px 14px;font-size:11px;line-height:14px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#ffffff;">
                                                    {!! $chip !!}
                                                </td>
                                            </tr>
                                        </table>
                                        <h1 class="pl-hero-title" style="margin:16px 0 10px;font-size:30px;line-height:36px;font-weight:800;letter-spacing:-0.4px;color:#ffffff;">
                                            {{ $title }}
                                        </h1>
                                        <p class="pl-hero-text" style="margin:0 auto;max-width:430px;font-size:15px;line-height:23px;color:#fde7f3;">
                                            {{ $greeting }} {{ $lead }}
                                        </p>
                                    </td>
                                </tr>

                                <tr>
                                    <td class="pl-body" style="padding:0 30px 30px;">

                                        {{-- Invoice sheet, overlapping the hero --}}
                                        <table role="presentation" class="pl-invoice" width="100%" cellpadding="0" cellspacing="0" border="0"
                                            style="margin-top:-80px;background-color:#ffffff;border:1px solid #f1e4ef;border-radius:20px;box-shadow:0 10px 30px rgba(17,24,39,0.08);">
                                            <tr>
                                                <td class="pl-invoice-inner" style="padding:26px 26px 22px;">

                                                    {{-- Head: label and status --}}
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                        <tr>
                                                            <td style="font-size:11px;line-height:16px;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:{{ $brand_color }};">
                                                                Invoice{{ $invoice_number !== '' ? ' #' . $invoice_number : '' }}
                                                            </td>
                                                            <td align="right">
                                                                <span style="display:inline-block;background-color:#fff7ed;border:1px solid #fed7aa;color:#9a3412;border-radius:999px;padding:3px 10px;font-size:11px;line-height:15px;font-weight:700;letter-spacing:0.4px;text-transform:uppercase;">
                                                                    Due {{ $due_date }}
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    </table>

                                                    {{-- Amount --}}
                                                    <p style="margin:18px 0 0;font-size:13px;line-height:18px;font-weight:600;color:#6b7280;">
                                                        Amount due
                                                    </p>
                                                    <p style="margin:2px 0 4px;">
                                                        <span class="pl-amount" style="font-size:46px;line-height:52px;font-weight:800;letter-spacing:-1.2px;color:#111827;">{{ $amount }}</span>
                                                        <span style="font-size:14px;line-height:20px;font-weight:600;color:#9ca3af;">&nbsp;USD</span>
                                                    </p>
                                                    <p style="margin:0 0 20px;font-size:13px;line-height:20px;color:#6b7280;">
                                                        {{ $plan_name }}, {{ $period_label }}
                                                    </p>

                                                    {{-- Line item --}}
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                                        style="background-color:#faf7fb;border:1px solid #f1e4ef;border-radius:14px;">
                                                        <tr>
                                                            <td style="padding:14px 16px;">
                                                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                                    <tr>
                                                                        <td class="pl-stack" valign="top">
                                                                            <p style="margin:0;font-size:15px;line-height:21px;font-weight:700;color:#111827;word-break:break-word;">
                                                                                {{ $item_name }}
                                                                            </p>
                                                                            <p style="margin:2px 0 0;font-size:13px;line-height:19px;color:#6b7280;">
                                                                                Service period {{ $period_range }}
                                                                            </p>
                                                                        </td>
                                                                        <td class="pl-stack pl-line-amount" valign="top" align="right" style="white-space:nowrap;padding-left:12px;font-size:15px;line-height:21px;font-weight:800;color:#111827;">
                                                                            {{ $amount }}
                                                                        </td>
                                                                    </tr>
                                                                </table>
                                                            </td>
                                                        </tr>
                                                    </table>

                                                    {{-- Meta: issued, due, invoice --}}
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:18px;">
                                                        <tr>
                                                            <td class="pl-meta-cell" width="33%" valign="top">
                                                                <p style="margin:0;font-size:10px;line-height:14px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#9ca3af;">Issued</p>
                                                                <p style="margin:3px 0 0;font-size:14px;line-height:20px;font-weight:700;color:#111827;">{{ $issued_date }}</p>
                                                            </td>
                                                            <td class="pl-meta-cell" width="34%" valign="top" align="center">
                                                                <p style="margin:0;font-size:10px;line-height:14px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#9ca3af;">Due</p>
                                                                <p style="margin:3px 0 0;font-size:14px;line-height:20px;font-weight:700;color:#111827;">{{ $due_date }}</p>
                                                            </td>
                                                            <td class="pl-meta-cell" width="33%" valign="top" align="right">
                                                                <p style="margin:0;font-size:10px;line-height:14px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#9ca3af;">Billing</p>
                                                                <p style="margin:3px 0 0;font-size:14px;line-height:20px;font-weight:700;color:#111827;">Monthly</p>
                                                            </td>
                                                        </tr>
                                                    </table>

                                                    {{-- Total --}}
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:6px;border-top:1px dashed #e5d5e2;">
                                                        <tr>
                                                            <td style="padding-top:14px;font-size:14px;line-height:20px;font-weight:700;color:#111827;">Total due</td>
                                                            <td align="right" style="padding-top:14px;font-size:20px;line-height:24px;font-weight:800;color:{{ $brand_dark }};">{{ $amount }}</td>
                                                        </tr>
                                                    </table>

                                                </td>
                                            </tr>
                                        </table>

                                        {{-- Call to action: kept high so it is visible without scrolling on a phone --}}
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:26px 0 10px;">
                                            <tr>
                                                <td align="center">
                                                    <!--[if mso]>
                                                    <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="{{ $payment_url }}" style="height:56px;v-text-anchor:middle;width:320px;" arcsize="25%" stroke="f" fillcolor="{{ $brand_color }}">
                                                        <w:anchorlock/>
                                                        <center style="color:#ffffff;font-family:Arial,sans-serif;font-size:17px;font-weight:bold;">Pay {{ $amount }} securely</center>
                                                    </v:roundrect>
                                                    <![endif]-->
                                                    <!--[if !mso]><!-->
                                                    <a href="{{ $payment_url }}" target="_blank" class="pl-button"
                                                        style="display:inline-block;min-width:260px;text-align:center;text-decoration:none;color:#ffffff;background-color:{{ $brand_color }};background-image:linear-gradient(135deg,{{ $brand_color }} 0%,{{ $brand_dark }} 100%);padding:17px 34px;border-radius:14px;font-size:17px;line-height:22px;font-weight:800;letter-spacing:0.2px;box-shadow:0 8px 20px rgba(236,60,137,0.35);">
                                                        &#128274;&nbsp; Pay {{ $amount }} securely
                                                    </a>
                                                    <!--<![endif]-->
                                                </td>
                                            </tr>
                                            <tr>
                                                <td align="center" style="padding-top:12px;font-size:13px;line-height:19px;color:#6b7280;">
                                                    No login or saved card needed. Pay with any credit or debit card.
                                                </td>
                                            </tr>
                                        </table>

                                        {{-- How it works --}}
                                        <p style="margin:26px 0 12px;font-size:12px;line-height:16px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:#6b7280;">
                                            How it works
                                        </p>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;">
                                            <tr>
                                                @foreach ([
                                                    ['1', 'Open the link', 'Tap the button above to see your invoice.'],
                                                    ['2', 'Enter your card', 'Payments are processed securely by Stripe.'],
                                                    ['3', 'You are all set', 'The invoice is marked as paid right away.'],
                                                ] as [$step_number, $step_title, $step_text])
                                                    <td class="pl-steps-cell" width="33%" valign="top" style="padding:0 {{ $loop->last ? '0' : '8px' }} 0 0;">
                                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                                            style="background-color:{{ $brand_soft }};border:1px solid #fbe3ef;border-radius:14px;">
                                                            <tr>
                                                                <td style="padding:14px;">
                                                                    <div style="width:26px;height:26px;border-radius:999px;background-color:#ffffff;color:{{ $brand_dark }};font-size:12px;line-height:26px;font-weight:800;text-align:center;border:1px solid #fbcfe8;">
                                                                        {{ $step_number }}
                                                                    </div>
                                                                    <p style="margin:10px 0 2px;font-size:14px;line-height:19px;font-weight:700;color:#111827;">{{ $step_title }}</p>
                                                                    <p style="margin:0;font-size:13px;line-height:18px;color:#6b7280;">{{ $step_text }}</p>
                                                                </td>
                                                            </tr>
                                                        </table>
                                                    </td>
                                                @endforeach
                                            </tr>
                                        </table>

                                        {{-- Trust strip --}}
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;">
                                            <tr>
                                                <td class="pl-trust" bgcolor="#f9fafb" style="background-color:#f9fafb;border:1px solid #f0f0f3;border-radius:14px;padding:14px 18px;">
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                        <tr>
                                                            <td width="34" valign="top" style="padding-right:12px;font-size:20px;line-height:24px;">&#128737;&#65039;</td>
                                                            <td valign="top" style="font-size:13px;line-height:20px;color:#4b5563;">
                                                                <strong style="color:#111827;">Safe and private.</strong>
                                                                Your card details go straight to our payment processor and are never stored in this email or shared with anyone.
                                                            </td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                        </table>

                                        {{-- Fallback link for clients that block buttons --}}
                                        <p style="margin:0 0 6px;font-size:12px;line-height:18px;color:#9ca3af;">
                                            Button not working? Copy and paste this link into your browser:
                                        </p>
                                        <p style="margin:0 0 22px;font-size:12px;line-height:18px;word-break:break-all;">
                                            <a href="{{ $payment_url }}" target="_blank" style="color:{{ $brand_color }};text-decoration:underline;">{{ $payment_url }}</a>
                                        </p>

                                        {{-- Help --}}
                                        <p style="margin:0;font-size:14px;line-height:22px;color:#6b7280;">
                                            Questions about this invoice?
                                            <a href="{{ $support_url }}" target="_blank" style="color:{{ $brand_color }};text-decoration:none;font-weight:700;">Contact our team</a>, we are happy to help.
                                        </p>

                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td align="center" style="padding:24px 12px 0;">
                            <p style="margin:0 0 8px;font-size:12px;line-height:18px;color:#9ca3af;">
                                You received this invoice because you have an active SEO subscription with {{ $app_name }}.
                            </p>
                            <p style="margin:0 0 4px;font-size:12px;line-height:18px;color:#9ca3af;">
                                &copy; {{ date('Y') }} {{ $app_name }}. All rights reserved.
                            </p>
                            <p style="margin:0;font-size:11px;line-height:16px;color:#d1d5db;">
                                Sent to {{ $client_email }}
                            </p>
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->

            </td>
        </tr>
    </table>
</body>

</html>
