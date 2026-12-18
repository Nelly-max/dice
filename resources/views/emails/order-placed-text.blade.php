@php $ksh = fn ($n) => 'KES ' . number_format((float) $n); @endphp
Thank you, {{ $firstName }}!

Your order {{ $order->order_id }} has been placed. We'll let you know when it's on the way.

@foreach ($groups ?? [] as $group)
{{ $group['shop'] }}
@foreach ($group['items'] as $it)
- {{ $it['name'] }} x {{ $it['quantity'] }}: {{ $ksh($it['subtotal']) }}
@endforeach

@endforeach
Items: {{ $ksh($order->subtotal) }}
Delivery: {{ (float) $order->delivery_fee > 0 ? $ksh($order->delivery_fee) : 'Free' }}
@if ((float) $order->discount > 0)
Discount: -{{ $ksh($order->discount) }}
@endif
Total: {{ $ksh($order->total_amount) }}

@if ($cod)
Pay {{ $ksh($order->total_amount) }} on delivery.
@elseif ($payment)
Paid with M-Pesa{{ $payment->mpesa_receipt ? ', receipt ' . $payment->mpesa_receipt : '' }}.
@endif

Track your order: {{ $orderUrl }}

@php $supportTel = preg_replace('/\D/', '', config('smartmarket.contact.phone')); $supportShow = preg_replace('/^(\d{4})(\d{3})(\d{3})$/', '$1 $2 $3', $supportTel); @endphp
Need help with this order? Call us on {{ $supportShow }} and quote order no. {{ $order->order_id }}, reply to this email or write to {{ $infoEmail }}.
Smart Market
