<?php

namespace App\Http\Controllers;

use App\Mail\PaymentReceiptMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Services\MpesaService;
use App\Models\Ticket;
use App\Models\Payments;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Exception;
use Illuminate\Support\Facades\Mail;

class PaymentsController extends Controller
{
    protected MpesaService $mpesa;

    public function __construct(MpesaService $mpesa)
    {
        $this->mpesa = $mpesa;
    }

    // ---
    
    /**
     * Registers the C2B Validation and Confirmation URLs with Safaricom.
     * This should be a one-time operation.
     */
    public function registerC2BUrls(Request $request)
    {
        try {
            $validationUrl = env('MPESA_VALIDATION_URL');
            $confirmationUrl = env('MPESA_CONFIRMATION_URL');

            if (!$validationUrl || !$confirmationUrl) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'MPESA_VALIDATION_URL or MPESA_CONFIRMATION_URL not set in .env file.'
                ], 422);
            }

            $response = $this->mpesa->registerC2bUrls($validationUrl, $confirmationUrl);

            Log::info('C2B URL registration response', ['response' => $response]);

            // Check if the response indicates success
            if (isset($response['ResponseDescription']) && str_contains(strtolower($response['ResponseDescription']), 'success')) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'C2B URLs registered successfully.',
                    'details' => $response
                ]);
            } else {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to register C2B URLs.',
                    'details' => $response
                ], 500);
            }

        } catch (Exception $e) {
            Log::error('C2B URL registration failed', ['error' => $e->getMessage()]);
            return response()->json([
                'status' => 'error',
                'message' => 'An error occurred during C2B URL registration.',
                'error_message' => $e->getMessage()
            ], 500);
        }
    }

    // ---

    /**
     * Initiate payment (handles single and group ticket allocation/reservation).
     */
public function initiatePayment(Request $request)
{
    try {
        $validated = $request->validate([
            'customer.name' => 'required|string|max:255',
            'customer.email' => 'required|email',
            'customer.phone' => 'required|string',
            'items' => 'required|array|min:1',
            'items.*.ticket_id' => 'required|integer|exists:tickets,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'subtotal' => 'required|numeric|min:0',
            'total' => 'required|numeric|min:0',
        ]);
    } catch (ValidationException $e) {
        return response()->json([
            'status' => 'error',
            'errors' => $e->errors()
        ], 422);
    }

    $customer = $validated['customer'];
    $items = $validated['items'];

    try {
        $mpesaPhone = $this->normalizePhoneForMpesa($customer['phone']);
    } catch (\InvalidArgumentException $e) {
        Log::warning('initiatePayment: invalid phone', [
            'phone' => $customer['phone'],
            'err' => $e->getMessage()
        ]);
        return response()->json([
            'message' => 'Invalid phone number for Mpesa: ' . $e->getMessage()
        ], 422);
    }

    $callbackUrl = env('MPESA_STK_CALLBACK_URL') ?: url('/api/payments/callback');
    if (!is_string($callbackUrl) || trim($callbackUrl) === '') {
        Log::error('initiatePayment: MPESA STK callback URL is missing or invalid', [
            'env' => env('MPESA_STK_CALLBACK_URL')
        ]);
        return response()->json([
            'message' => 'Server misconfiguration: MPESA STK callback URL missing'
        ], 500);
    }

    try {
        $createdPayments = DB::transaction(function () use ($items, $customer, $mpesaPhone, $callbackUrl) {
            $payments = [];
            $availableStatuses = ['available', 'unused', 'open'];

            foreach ($items as $item) {
                $ticketId = (int)$item['ticket_id'];
                $qty = max(1, (int)($item['qty'] ?? 1));
                $unitPrice = (float)($item['unit_price'] ?? 0);
                $groupSize = max(1, (int)($item['group_size'] ?? 1));
                $ticketsConsumed = $qty * $groupSize;

                $ref = Ticket::findOrFail($ticketId);

                // Find eligible tickets
                $query = Ticket::query();
                if (!empty($ref->group_id)) {
                    $query->where('group_id', $ref->group_id);
                } elseif (!empty($ref->ticket_key)) {
                    $query->where('ticket_key', $ref->ticket_key);
                } else {
                    if ($ticketsConsumed > 1) {
                        throw new \RuntimeException("Cannot allocate multiple tickets for ticket id {$ticketId} (no group or ticket_key).");
                    }
                    $query->where('id', $ref->id);
                }

                $now = Carbon::now();
                $allocated = $query
                    ->whereIn('status', $availableStatuses)
                    ->where(function ($q) use ($now) {
                        $q->whereNull('reserved_until')->orWhere('reserved_until', '<=', $now);
                    })
                    ->limit($ticketsConsumed)
                    ->lockForUpdate()
                    ->get();

                if ($allocated->count() < $ticketsConsumed) {
                    $statusMessage = "Not enough available tickets (requested {$ticketsConsumed}).";
                    Log::info('initiatePayment: not enough available tickets', [
                        'requested' => $ticketsConsumed,
                        'allocated' => $allocated->count(),
                        'ref_ticket' => $ref->id,
                    ]);
                    throw new \RuntimeException($statusMessage);
                }

                // Create pending payment rows
                $created = [];
                foreach ($allocated as $alloc) {
                    $created[] = Payments::create([
                        'ticket_id' => $alloc->id,
                        'phone_number' => $mpesaPhone,
                        'amount' => $unitPrice,
                        'status' => 'pending',
                        'customer_name' => $customer['name'],   // ✅ saved here
                        'customer_email' => $customer['email'], // ✅ saved here
                        'meta' => json_encode($item),
                        'mpesa_receipt_number' => null,
                        'checkout_request_id' => null,
                    ]);
                }

                $totalAmount = $unitPrice * count($created);
                $description = "Payment for " . count($created) . " x ticket(s) (ref {$ref->id})";

                $stkResp = $this->mpesa->stkPush(
                    $mpesaPhone,
                    $totalAmount,
                    'PAYMENT-' . Str::upper(Str::random(8)) . '-' . time(),
                    $callbackUrl,
                    $description
                );

                if (!isset($stkResp['CheckoutRequestID'])) {
                    foreach ($created as $p) {
                        $p->update(['status' => 'failed']);
                    }
                    Log::error('initiatePayment: mpesa push failed', [
                        'mpesa' => $stkResp,
                        'ref' => $ref->id
                    ]);
                    throw new \RuntimeException("Mpesa initiation failed for ticket {$ref->id}");
                }

                $checkoutRequestId = $stkResp['CheckoutRequestID'];

                foreach ($created as $index => $p) {
                    $p->checkout_request_id = $checkoutRequestId;
                    $p->save();

                    $allocTicket = $allocated[$index];
                    $allocTicket->status = 'reserved';
                    $allocTicket->reserved_until = Carbon::now()->addMinutes((int)config('tickets.reservation_minutes', 15));
                    $allocTicket->save();

                    $payments[] = $p->fresh();
                }
            }

            return $payments;
        }, 5);

        return response()->json([
            'status' => 200,
            'message' => 'STK push initiated. Complete payment on phone.',
            'payments' => $createdPayments ?? [],
        ], 200);
    } catch (\Throwable $e) {
        Log::error('initiatePayment error', [
            'message' => $e->getMessage(),
            'trace' => $e instanceof \Exception ? $e->getTraceAsString() : null,
            'payload' => $request->all()
        ]);
        return response()->json([
            'message' => 'Could not initiate payment: ' . $e->getMessage()
        ], 500);
    }
}

    /**
     * Normalize phone for Mpesa: return string like "2547XXXXXXXX".
     * Accepts: "0710...", "+254710...", "254710...", "710..." (will prepend 254)
     */
    protected function normalizePhoneForMpesa($raw)
    {
        $s = trim((string)$raw);
        if ($s === '') {
            throw new \InvalidArgumentException('empty phone');
        }

        // remove non-digits and leading plus
        $s = preg_replace('/[^\d\+]/', '', $s);
        if (strpos($s, '+') === 0) $s = substr($s, 1);

        // 0710xxxxxxx -> 254710xxxxxxx
        if (preg_match('/^0(7|1)\d{8}$/', $s)) {
            return '254' . substr($s, 1);
        }

        // 7xxxxxxxx -> 2547xxxxxxxx
        if (preg_match('/^7\d{8}$/', $s)) {
            return '254' . $s;
        }

        // already 254...
        if (preg_match('/^254\d{8,}$/', $s)) {
            return $s;
        }

        throw new \InvalidArgumentException('Could not normalize phone to Mpesa format (expected 071..., 7..., +254..., or 254...)');
    }

    /**
     * Mpesa STK callback handler.
     */
public function stkCallback(Request $request)
{
    // 🔹 Raw request content and headers
    $raw = (string) $request->getContent();
    $headers = $request->headers->all();

    try {
        $dump = [
            'timestamp'    => now()->toIso8601String(),
            'remote_addr'  => $request->ip(),
            'headers'      => $headers,
            'raw_body'     => $raw,
        ];
        file_put_contents(
            storage_path('logs/mpesa_callbacks_raw.log'),
            json_encode($dump) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    } catch (\Throwable $e) {
        Log::warning('mpesa.callback.raw_log_failed', ['err' => $e->getMessage()]);
    }

    Log::info('Mpesa STK callback (raw)', [
        'remote_ip' => $request->ip(),
        'headers'   => $headers,
        'raw'       => $raw,
    ]);

    // 🔹 Decode JSON payload
    $payload = null;
    try {
        $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (\Throwable $e) {
        $payload = $request->json()->all();
    }

    Log::info('Mpesa STK callback (decoded)', ['payload' => $payload]);

    $stk = data_get($payload, 'Body.stkCallback');
    if (!$stk) {
        Log::info('Mpesa STK callback ignored (no Body.stkCallback)', ['payload' => $payload]);
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Ignored'], 200);
    }

    $checkoutRequestId = data_get($stk, 'CheckoutRequestID');
    $resultCode        = (int) data_get($stk, 'ResultCode', -1);
    $resultDesc        = data_get($stk, 'ResultDesc');

    if (!$checkoutRequestId) {
        Log::warning('Mpesa STK callback: missing CheckoutRequestID', ['stk' => $stk]);
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted'], 200);
    }

    $payments = Payments::where('checkout_request_id', $checkoutRequestId)->get();
    Log::info('Mpesa STK callback: payments found', [
        'checkout' => $checkoutRequestId,
        'count'    => $payments->count()
    ]);

    if ($payments->isEmpty()) {
        Log::warning('Mpesa STK callback: no payments found for checkout', [
            'checkout' => $checkoutRequestId,
            'stk'      => $stk
        ]);
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted'], 200);
    }

    // 🔹 Parse metadata from callback
    $items = data_get($stk, 'CallbackMetadata.Item', []);
    $meta  = $this->parseCallbackItems($items);

    Log::info('Mpesa STK callback: parsed metadata', [
        'meta'       => $meta,
        'ResultCode' => $resultCode,
        'ResultDesc' => $resultDesc
    ]);

    $receiptNumber = $meta['MpesaReceiptNumber'] ?? null;
    $amount        = $meta['Amount'] ?? null;
    $phone         = $meta['PhoneNumber'] ?? null;

    DB::transaction(function () use (
        $payments, $resultCode, $meta, $receiptNumber, $amount, $phone, $checkoutRequestId, $payload
    ) {
        foreach ($payments as $payment) {
            try {
                $payment->raw_callback = json_encode($payload);

                if ($resultCode === 0) {
                    $payment->mpesa_receipt_number = $receiptNumber ?? $payment->mpesa_receipt_number;
                    $payment->status = 'paid';
                } else {
                    if ($payment->status === 'pending') {
                        $payment->status = 'failed';
                    }
                }

                $payment->save();
            } catch (\Throwable $e) {
                Log::warning('mpesa.callback.save_failed', [
                    'err'        => $e->getMessage(),
                    'payment_id' => $payment->id
                ]);
            }
        }

        // 🔹 Fetch all tickets linked to this checkout
        $ticketIds = $payments->pluck('ticket_id')->unique()->values()->all();
        $tickets   = \App\Models\Ticket::whereIn('id', $ticketIds)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($resultCode === 0) {
            foreach ($payments as $payment) {
                $ticket = $tickets->get($payment->ticket_id);

                if ($ticket && $ticket->status !== 'sold') {
                    $ticket->status          = 'sold';
                    $ticket->mpesa_reference = $payment->mpesa_receipt_number ?? $receiptNumber;
                    $ticket->purchaser_phone = $payment->phone_number ?? $phone ?? $ticket->purchaser_phone;
                    $ticket->sold_at         = now();
                    $ticket->reserved_until  = null;

                    // 🔹 QR payload
                    $payloadQr = [
                        'ticket_number' => $ticket->ticket_number,
                        'sold_at'       => $ticket->sold_at->toIso8601String(),
                        'hmac'          => hash_hmac(
                            'sha256',
                            $ticket->ticket_number . '|' . ($ticket->mpesa_reference ?? ''),
                            env('APP_TICKET_HMAC_SECRET', '')
                        ),
                    ];

                    // 🔹 Generate QR PNG
                    $png = \SimpleSoftwareIO\QrCode\Facades\QrCode::format('png')
                        ->size(400)
                        ->errorCorrection('H')
                        ->encoding('UTF-8')
                        ->generate(json_encode($payloadQr));

                    $filename = 'qrcodes/' . $ticket->ticket_number . '.png';
                   Storage::put('public/qrcodes/' . $ticket->ticket_number . '.png', $png);

                    $ticket->qr_path = 'storage/' . $filename;
                    $ticket->payload = $payloadQr;
                    $ticket->save();
                }

               // 📧 Send email receipt via Gmail API (only if email was captured at initiation)
if ($payment->customer_email) {
    try {
        $token = \App\Models\GoogleToken::first();
        if (!$token) {
            throw new \Exception("Google token not found in database");
        }

        $gmail = new \App\Services\GmailService(
            $token->access_token,
            $token->refresh_token
        );

        // Render your Blade email template into HTML
        $htmlBody = view('emails.payment_receipt', [
            'payment' => $payment,
            'ticket'  => $ticket,
            'customerName' => $payment->customer_name,
            'customerEmail' => $payment->customer_email,
            'amount' => $payment->amount,   
            'receipt' => $payment->mpesa_receipt_number,
            'status' => $payment->status,
            'ticketNumber' => $ticket?->ticket_number,
            'qrPath' => $ticket?->qr_path,

        ])->render();

        $gmail->sendEmail(
            $payment->customer_email,
            "Your Ticket Receipt",
            $htmlBody
        );

        Log::info('mpesa.callback.gmail_sent', [
            'email'      => $payment->customer_email,
            'payment_id' => $payment->id,
        ]);

    } catch (\Throwable $e) {
        Log::error('mpesa.callback.gmail_failed', [
            'err'        => $e->getMessage(),
            'payment_id' => $payment->id
        ]);
    }
}



            }
        } else {
            // 🔹 Rollback reserved tickets if payment failed
            foreach ($tickets as $ticket) {
                if ($ticket->status === 'reserved') {
                    $ticket->status         = 'unused';
                    $ticket->reserved_until = null;
                    $ticket->save();
                }
            }
        }
    });

    return response()->json([
        'status'              => $resultCode === 0 ? 'success' : 'failed',
        'message'             => $resultCode === 0 ? 'Payment processed successfully' : 'Payment failed',
        'checkout_request_id' => $checkoutRequestId,
        'receipt'             => $receiptNumber,
        'amount'              => $amount,
        'phone'               => $phone,
    ], 200);
}


/**
 * Helper to convert CallbackMetadata.Item array to associative map
 */
protected function parseCallbackItems(array $items): array
{
    $out = [];
    foreach ($items as $item) {
        // Safaricom sometimes uses Name/Value keys
        if (isset($item['Name']) || isset($item['name'])) {
            $name = $item['Name'] ?? $item['name'];
            $value = $item['Value'] ?? $item['value'] ?? null;
            $out[$name] = $value;
        } elseif (isset($item['Key']) || isset($item['key'])) {
            $name = $item['Key'] ?? $item['key'];
            $value = $item['Value'] ?? $item['value'] ?? null;
            $out[$name] = $value;
        } else {
            // fallback: push raw
            $out[] = $item;
        }
    }
    return $out;
}

    /**
     * Mpesa Confirmation handler (for C2B transactions).
     */
    public function mpesaConfirmation(Request $request)
    {
        $payload = $request->json()->all();
        Log::info('Mpesa C2B Confirmation', ['payload' => $payload]);

        // Mpesa sends the confirmation data directly in the request body
        $transactionId = data_get($payload, 'TransID');
        $billRefNumber = data_get($payload, 'BillRefNumber');
        $amount = (float)data_get($payload, 'TransAmount');
        $phoneNumber = data_get($payload, 'MSISDN');
        $transTime = data_get($payload, 'TransTime');
        $transTimeCarbon = Carbon::createFromFormat('YmdHis', $transTime);

        if (!$transactionId || !$billRefNumber) {
            Log::warning('Mpesa C2B Confirmation: missing essential data', ['payload' => $payload]);
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid Request']);
        }

        try {
            DB::transaction(function () use ($payload, $transactionId, $billRefNumber, $amount, $phoneNumber, $transTimeCarbon) {
                // Find and update the corresponding payments or create a new payment record
                // This logic is crucial and depends on your business rules. 
                // A common approach is to use the `BillRefNumber` to identify the order or ticket.
                // For this example, we'll assume the BillRefNumber matches your `AccountReference` or a custom reference in your system.
                
                // Example: find an existing payment record
                $payment = Payments::where('mpesa_receipt_number', $transactionId)->first();
                if (!$payment) {
                    // This could be a new, unexpected C2B payment. Create a new record.
                    $payment = Payments::create([
                        'ticket_id' => null, // You'll need logic to link this
                        'phone_number' => $phoneNumber,
                        'amount' => $amount,
                        'status' => 'paid',
                        'mpesa_receipt_number' => $transactionId,
                        'customer_name' => null,
                        'customer_email' => null,
                        'meta' => $payload,
                        'checkout_request_id' => null,
                    ]);
                    
                    // Add your logic here to link the payment to a ticket or order based on the `BillRefNumber`
                    // For example:
                    // $ticket = Ticket::where('order_ref', $billRefNumber)->first();
                    // if ($ticket) {
                    //     $ticket->update(['status' => 'sold', 'mpesa_reference' => $transactionId]);
                    //     $payment->update(['ticket_id' => $ticket->id]);
                    // }
                } else {
                    // If a record exists (e.g., from an STK push), update it
                    $payment->update([
                        'status' => 'paid',
                        'mpesa_receipt_number' => $transactionId,
                        // Update other fields as needed
                    ]);
                }
            });

            Log::info('Mpesa C2B Confirmation: Transaction processed successfully', ['transactionId' => $transactionId]);

            // Respond with the required XML/JSON response to acknowledge receipt
            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'C2B Confirmation received successfully']);

        } catch (Exception $e) {
            Log::error('Mpesa C2B Confirmation processing failed', ['error' => $e->getMessage(), 'payload' => $payload]);
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'An error occurred on the server']);
        }
    }


    /**
     * Convert MPESA CallbackMetadata.Item array into name => value map.
     * Safaricom typically returns items like:
     * [
     * ['Name' => 'Amount', 'Value' => 100],
     * ['Name' => 'MpesaReceiptNumber', 'Value' => 'ABC123'],
     * ...
     * ]
     */
    

    public function status(string $checkoutRequestId)
    {
        // load payments and related ticket info (if Payments has ticket() relation)
        $payments = Payments::with('ticket')
            ->where('checkout_request_id', $checkoutRequestId)
            ->get();

        if ($payments->isEmpty()) {
            return response()->json(['status' => 'not_found', 'message' => 'No payments for that CheckoutRequestID'], 404);
        }

        // counts by status
        $counts = $payments->groupBy('status')->map->count()->toArray();
        $total = $payments->count();
        $paid = $counts['paid'] ?? 0;
        $pending = $counts['pending'] ?? 0;
        $failed = $counts['failed'] ?? 0;

        // overall/aggregate status rules:
        // - all paid -> paid
        // - some paid, some not -> partial
        // - all pending -> pending
        // - all failed -> failed
        // - otherwise -> unknown
        if ($paid === $total) {
            $overall = 'paid';
        } elseif ($paid > 0 && $paid < $total) {
            $overall = 'partial';
        } elseif (($pending === $total) && $pending > 0) {
            $overall = 'pending';
        } elseif (($failed === $total) && $failed > 0) {
            $overall = 'failed';
        } else {
            $overall = 'unknown';
        }

        // build payment payload (minimal and useful)
        $paymentsData = $payments->map(function ($p) {
            return [
                'id' => $p->id,
                'ticket_id' => $p->ticket_id,
                'ticket_number' => $p->ticket->ticket_number ?? null, // if relation exists
                'amount' => (float)$p->amount,
                'status' => $p->status,
                'customer_name' => $p->customer_name,
                'customer_email' => $p->customer_email,
                'phone_number' => $p->phone_number,
                'mpesa_receipt_number' => $p->mpesa_receipt_number,
                'created_at' => $p->created_at?->toDateTimeString(),
                'updated_at' => $p->updated_at?->toDateTimeString(),
            ];
        })->values();

        return response()->json([
            'checkout_request_id' => $checkoutRequestId,
            'overall_status' => $overall,
            'total_payments' => $total,
            'counts' => $counts,
            'payments' => $paymentsData,
        ], 200);
    }

    // Admin CRUD methods
    public function index()
    {
        return Payments::with('ticket')->latest()->paginate(50);
    }

    public function show($id)
    {
        return Payments::with('ticket')->findOrFail($id);
    }

    public function destroy($id)
    {
        Payments::findOrFail($id)->delete();
        return response()->json(['message' => 'Deleted']);
    }
}