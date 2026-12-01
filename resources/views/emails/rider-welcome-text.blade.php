Welcome to Smart Market Riders, {{ $firstName }}!

We have received your rider application{{ $riderAccount ? ' (rider account ' . $riderAccount . ')' : '' }}. Our team will check your details and documents, and we will let you know as soon as your account is approved.

WHAT HAPPENS NEXT
1. We review your application and documents.
2. Once approved, go online from the Hub and keep Smart Market open on your phone.
3. Delivery requests near you pop up with the shop, the distance and a short timer. Tap Accept to take one.
4. Follow the in-app map to the shop, collect the order, and deliver it to the customer.

HOW YOU GET PAID
You keep {{ $keep }}% of the delivery fee on every delivery you complete. Smart Market keeps a {{ $fee }}% service fee per delivery.
Example: on a KES 200 delivery fee you receive KES {{ 200 * $keep / 100 }} and the service fee is KES {{ 200 * $fee / 100 }}.
Your earnings are paid to your M-Pesa number{{ $mpesaNumber ? ' ' . $mpesaNumber : '' }}. Keep it up to date on your rider account.

THE RIDER TERMS IN SHORT
- A {{ $fee }}% service fee is deducted from the delivery fee of every delivery you complete.
- Your details, ID, licence and vehicle documents must be true and kept up to date.
- Only accept deliveries you can complete, and handle every order with care.
- Confirm a delivery only after the customer has received the order.
- Keep customers' and shops' details private and use them only for the delivery.
- Follow traffic laws and ride safely.
- Accounts can be suspended for fraud, misconduct or repeated complaints.
This is a summary. The full Terms and Conditions apply: {{ $termsUrl }}

Your rider account: {{ $hubUrl }}

Questions? Reply to this email or write to {{ $teamEmail }}.
Smart Market Team
