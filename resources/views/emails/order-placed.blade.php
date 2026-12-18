{{-- "Order placed" email (App\Mail\OrderPlaced). Inline styles: email apps ignore <style>. --}}
@php
    $ksh = fn ($n) => 'KES ' . number_format((float) $n);
    $placed = $order->placed_at ?? $order->created_at;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order {{ $order->order_id }} placed</title>
</head>
<body style="margin:0;padding:0;background:#f2f6f3;font-family:Arial,Helvetica,sans-serif;color:#102017;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f6f3;padding:24px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">

            <tr><td style="background:#15803d;padding:28px 28px 24px;color:#ffffff;">
                <div style="font-size:13px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;opacity:.85;">Smart Market</div>
                <div style="font-size:24px;font-weight:bold;margin-top:6px;">Thank you, {{ $firstName }}!</div>
                <div style="font-size:15px;margin-top:6px;line-height:1.5;opacity:.95;">Your order has been placed. We'll let you know when it's on the way.</div>
            </td></tr>

            <tr><td style="padding:22px 28px 4px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f6f3;border-radius:12px;">
                    <tr>
                        <td style="padding:14px 16px;font-size:13px;color:#475569;">Order number<br><strong style="font-size:17px;color:#102017;">{{ $order->order_id }}</strong></td>
                        <td style="padding:14px 16px;font-size:13px;color:#475569;" align="right">Placed<br><strong style="font-size:15px;color:#102017;">{{ $placed ? \Illuminate\Support\Carbon::parse($placed)->format('j M Y, g:i a') : '' }}</strong></td>
                    </tr>
                </table>
            </td></tr>

            <tr><td style="padding:14px 28px 4px;font-size:15px;line-height:1.5;">
                @foreach ($groups ?? [] as $group)
                    <div style="margin:14px 0 6px;font-weight:bold;color:#15803d;">
                        {{ $group['shop'] }}@if (!empty($group['market']))<span style="font-weight:normal;color:#64748b;"> · {{ $group['market'] }}</span>@endif
                    </div>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                        @foreach ($group['items'] as $it)
                            <tr>
                                <td style="padding:7px 0;border-bottom:1px solid #eef2ef;font-size:14px;">{{ $it['name'] }} <span style="color:#64748b;">× {{ $it['quantity'] }}</span></td>
                                <td style="padding:7px 0;border-bottom:1px solid #eef2ef;font-size:14px;white-space:nowrap;" align="right">{{ $ksh($it['subtotal']) }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endforeach

                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:14px;font-size:14px;">
                    <tr><td style="padding:4px 0;color:#475569;">Items</td><td align="right" style="padding:4px 0;">{{ $ksh($order->subtotal) }}</td></tr>
                    <tr><td style="padding:4px 0;color:#475569;">Delivery</td><td align="right" style="padding:4px 0;">{{ (float) $order->delivery_fee > 0 ? $ksh($order->delivery_fee) : 'Free' }}</td></tr>
                    @if ((float) $order->discount > 0)
                        <tr><td style="padding:4px 0;color:#475569;">Discount</td><td align="right" style="padding:4px 0;">− {{ $ksh($order->discount) }}</td></tr>
                    @endif
                    <tr><td style="padding:10px 0 4px;font-weight:bold;font-size:16px;border-top:1px solid #e3ebe6;">Total</td><td align="right" style="padding:10px 0 4px;font-weight:bold;font-size:16px;border-top:1px solid #e3ebe6;">{{ $ksh($order->total_amount) }}</td></tr>
                </table>

                <p style="margin:14px 0 0;font-size:14px;color:#475569;">
                    @if ($cod)
                        Pay <strong style="color:#102017;">{{ $ksh($order->total_amount) }}</strong> on delivery.
                    @elseif ($payment)
                        Paid with M-Pesa{!! $payment->mpesa_receipt ? ', receipt <strong style="color:#102017;">' . e($payment->mpesa_receipt) . '</strong>' : '' !!}.
                    @else
                        Payment received.
                    @endif
                </p>

                <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 8px;">
                    <tr><td style="border-radius:12px;background:#15803d;">
                        <a href="{{ $orderUrl }}" style="display:inline-block;padding:13px 22px;color:#ffffff;font-weight:bold;text-decoration:none;font-size:15px;">Track my order</a>
                    </td></tr>
                </table>
            </td></tr>

            <tr><td style="padding:18px 28px 26px;font-size:13px;line-height:1.6;color:#64748b;border-top:1px solid #e3ebe6;">
@php $supportTel = preg_replace('/\D/', '', config('smartmarket.contact.phone')); $supportShow = preg_replace('/^(\d{4})(\d{3})(\d{3})$/', '$1 $2 $3', $supportTel); @endphp
                Need help with this order? Call us on <a href="tel:{{ $supportTel }}" style="color:#15803d;font-weight:bold;">{{ $supportShow }}</a> and quote order no. {{ $order->order_id }}, reply to this email or write to <a href="mailto:{{ $infoEmail }}" style="color:#15803d;">{{ $infoEmail }}</a>.<br>
                Smart Market
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
