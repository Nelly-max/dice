{{-- Sent when someone applies to be a rider (App\Mail\RiderWelcome): a short "received" note only.
     The terms and payment details come in the activation email the hub sends on approval.
     Inline styles: email apps ignore <style>. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>We have received your rider application</title>
</head>
<body style="margin:0;padding:0;background:#f2f6f3;font-family:Arial,Helvetica,sans-serif;color:#102017;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f6f3;padding:24px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:16px;overflow:hidden;">

            <tr><td style="background:#15803d;padding:24px 28px;color:#ffffff;">
                <div style="font-size:13px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;opacity:.85;">Smart Market Riders</div>
                <div style="font-size:22px;font-weight:bold;margin-top:6px;">Hello {{ $firstName }},</div>
            </td></tr>

            <tr><td style="padding:22px 28px 24px;font-size:15px;line-height:1.6;">
                <p style="margin:0 0 12px;">Thank you for applying to deliver with Smart Market. We have received your rider application and our team is reviewing it.</p>
                <p style="margin:0;">We will let you know by SMS and email as soon as your account is activated.</p>
            </td></tr>

            <tr><td style="padding:16px 28px 22px;font-size:13px;line-height:1.6;color:#64748b;border-top:1px solid #e3ebe6;">
                Questions? Reply to this email or write to <a href="mailto:{{ $teamEmail }}" style="color:#15803d;">{{ $teamEmail }}</a>.<br>
                Smart Market Team
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
