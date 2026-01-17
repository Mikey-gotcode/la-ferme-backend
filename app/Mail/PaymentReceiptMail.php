<?php

namespace App\Mail;

use App\Models\Payments;
use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PaymentReceiptMail extends Mailable
{
    use Queueable, SerializesModels;

    public $payment;
    public $ticket;

    /**
     * Create a new message instance.
     */
    public function __construct(Payments $payment, Ticket $ticket = null)
    {
        $this->payment = $payment;
        $this->ticket  = $ticket;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        $email = $this->subject('Your Payment Receipt')
                      ->view('emails.payment_receipt')
                      ->with([
                          'customerName'  => $this->payment->customer_name,
                          'customerEmail' => $this->payment->customer_email,
                          'amount'        => $this->payment->amount,
                          'receipt'       => $this->payment->mpesa_receipt_number,
                          'status'        => $this->payment->status,
                          'ticketNumber'  => $this->ticket?->ticket_number,
                          'qrPath'        => $this->ticket?->qr_path,
                      ]);

        // 📎 Attach QR code if ticket + QR exists
        if ($this->ticket && $this->ticket->qr_path) {
            $path = public_path($this->ticket->qr_path);
            if (file_exists($path)) {
                $email->attach($path, [
                    'as'   => 'ticket-qr.png',
                    'mime' => 'image/png',
                ]);
            }
        }

        return $email;
    }
}
