{{-- Welcome email for a new rider (App\Mail\RiderWelcome). Inline styles: email apps ignore <style>. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to Smart Market Riders</title>
</head>
<body style="margin:0;padding:0;background:#f2f6f3;font-family:Arial,Helvetica,sans-serif;color:#102017;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f6f3;padding:24px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">

            <tr><td style="background:#15803d;padding:28px 28px 24px;color:#ffffff;">
                <div style="font-size:13px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;opacity:.85;">Smart Market Riders</div>
                <div style="font-size:24px;font-weight:bold;margin-top:6px;">Welcome, {{ $firstName }}!</div>
                <div style="font-size:15px;margin-top:6px;line-height:1.5;opacity:.95;">Thank you for applying to deliver with Smart Market.</div>
            </td></tr>

            <tr><td style="padding:24px 28px 8px;font-size:15px;line-height:1.6;">
                <p style="margin:0 0 14px;">We have received your rider application{!! $riderAccount ? ' (rider account <strong>' . e($riderAccount) . '</strong>)' : '' !!}. Our team will check your details and documents, and we will let you know as soon as your account is approved.</p>

                <h2 style="font-size:17px;margin:22px 0 8px;color:#15803d;">What happens next</h2>
                <ol style="margin:0 0 6px;padding-left:20px;">
                    <li style="margin-bottom:6px;">We review your application and documents.</li>
                    <li style="margin-bottom:6px;">Once approved, go online from the Hub and keep Smart Market open on your phone.</li>
                    <li style="margin-bottom:6px;">Delivery requests near you pop up with the shop, the distance and a short timer. Tap <strong>Accept</strong> to take one.</li>
                    <li>Follow the in-app map to the shop, collect the order, and deliver it to the customer.</li>
                </ol>

                <h2 style="font-size:17px;margin:22px 0 8px;color:#15803d;">How you get paid</h2>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f6f3;border-radius:12px;">
                    <tr><td style="padding:14px 16px;font-size:15px;line-height:1.6;">
                        You keep <strong>{{ $keep }}%</strong> of the delivery fee on every delivery you complete.
                        Smart Market keeps a <strong>{{ $fee }}% service fee</strong> per delivery.<br>
                        <span style="color:#475569;">Example: on a KES 200 delivery fee you receive KES {{ 200 * $keep / 100 }} and the service fee is KES {{ 200 * $fee / 100 }}.</span>
                    </td></tr>
                </table>
                <p style="margin:12px 0 0;">Your earnings are paid to your M-Pesa number{!! $mpesaNumber ? ' <strong>' . e($mpesaNumber) . '</strong>' : '' !!}. You can follow your deliveries and earnings in the Hub. If your M-Pesa number changes, update it on your rider account so payments reach you.</p>

                <h2 style="font-size:17px;margin:22px 0 8px;color:#15803d;">The rider terms in short</h2>
                <ul style="margin:0;padding-left:20px;">
                    <li style="margin-bottom:6px;">A {{ $fee }}% service fee is deducted from the delivery fee of every delivery you complete.</li>
                    <li style="margin-bottom:6px;">Your details, ID, licence and vehicle documents must be true and kept up to date.</li>
                    <li style="margin-bottom:6px;">Only accept deliveries you can complete, and handle every order with care.</li>
                    <li style="margin-bottom:6px;">Confirm a delivery only after the customer has received the order.</li>
                    <li style="margin-bottom:6px;">Keep customers' and shops' details private and use them only for the delivery.</li>
                    <li style="margin-bottom:6px;">Follow traffic laws and ride safely.</li>
                    <li>Accounts can be suspended for fraud, misconduct or repeated complaints.</li>
                </ul>
                <p style="margin:12px 0 0;font-size:14px;color:#475569;">This is a summary. The full <a href="{{ $termsUrl }}" style="color:#15803d;">Terms and Conditions</a> apply.</p>

                <table role="presentation" cellpadding="0" cellspacing="0" style="margin:26px 0 8px;">
                    <tr><td style="border-radius:12px;background:#15803d;">
                        <a href="{{ $hubUrl }}" style="display:inline-block;padding:13px 22px;color:#ffffff;font-weight:bold;text-decoration:none;font-size:15px;">Open my rider account</a>
                    </td></tr>
                </table>
            </td></tr>

            <tr><td style="padding:18px 28px 26px;font-size:13px;line-height:1.6;color:#64748b;border-top:1px solid #e3ebe6;">
                Questions? Reply to this email or write to <a href="mailto:{{ $teamEmail }}" style="color:#15803d;">{{ $teamEmail }}</a>.<br>
                Smart Market Team
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
