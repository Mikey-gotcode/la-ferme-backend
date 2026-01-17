@component('mail::message')
# Payment Receipt

Hello {{ $payment->customer_name ?? 'Customer' }},

We have received your payment successfully. 🎉

**Payment Details:**
- Amount: KES {{ number_format($payment->amount, 2) }}
- M-Pesa Receipt Number: **{{ $payment->mpesa_receipt_number }}**
- Phone: {{ $payment->phone_number }}
- Date: {{ $payment->updated_at->format('d M Y, H:i A') }}

@if(isset($ticket))
**Ticket Details:**
- Ticket Number: {{ $ticket->ticket_number }}
- Status: {{ ucfirst($ticket->status) }}

@if($ticket->qr_path)
You can download your QR code ticket below:
@component('mail::button', ['url' => asset($ticket->qr_path)])
Download Ticket QR
@endcomponent
@endif
@endif

Thank you for your purchase!

Regards,  
**{{ config('app.name') }} Team**
@endcomponent
