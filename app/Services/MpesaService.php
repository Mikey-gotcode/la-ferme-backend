<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
//use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Exception;

class MpesaService
{
    protected string $base;

    public function __construct()
    {
        $this->base = rtrim(env('MPESA_BASE_URL', 'https://sandbox.safaricom.co.ke'), '/');
    }

    /**
     * Get access token from Daraja. Cached for 50 minutes.
     *
     * @return string
     * @throws Exception
     */
    public function getAccessToken(): string
    {
        return Cache::remember('mpesa_access_token', 3000, function () {
            $key = env('MPESA_CONSUMER_KEY');
            $secret = env('MPESA_CONSUMER_SECRET');

            if (!$key || !$secret) {
                throw new Exception('MPESA_CONSUMER_KEY or MPESA_CONSUMER_SECRET not configured.');
            }

            $resp = Http::withBasicAuth($key, $secret)
                ->acceptJson()
                ->withOptions(['verify' => false]) // 👈 ignore SSL certificate
                ->get($this->base . '/oauth/v1/generate?grant_type=client_credentials');

                Log::debug('mpesa.token.response', ['status'=>$resp->status(),'body'=>$resp->body()]);

            if (!$resp->successful()) {
                throw new Exception('Mpesa token error: ' . $resp->body());
            }

            $json = $resp->json();
            return $json['access_token'] ?? throw new Exception('Mpesa token not returned');
        });
    }

    /**
     * Register validation and confirmation URLs for C2B transactions.
     *
     * @param string $validationUrl
     * @param string $confirmationUrl
     * @param string $responseType
     * @return array
     */
    public function registerC2bUrls(string $validationUrl, string $confirmationUrl, string $responseType = 'Completed'): array
    {
        $token = $this->getAccessToken();
        $shortcode = env('MPESA_SHORTCODE');

        if (!$shortcode) {
            throw new Exception('MPESA_SHORTCODE not configured.');
        }

        $body = [
            "ShortCode" => $shortcode,
            "ResponseType" => $responseType,
            "ValidationURL" => $validationUrl,
            "ConfirmationURL" => $confirmationUrl
        ];

        $resp = Http::withToken($token)
            ->acceptJson()
            ->post($this->base . '/mpesa/c2b/v1/registerurl', $body);

        return $resp->json();
    }

    protected function maskArray(array $arr, array $keysToMask = ['Password','passkey','MPESA_CONSUMER_SECRET','MPESA_CONSUMER_KEY','SecurityCredential']) {
    foreach ($arr as $k => $v) {
        foreach ($keysToMask as $maskKey) {
            if (stripos($k, $maskKey) !== false) {
                $arr[$k] = substr($v, 0, 8) . '***';
            }
        }
    }
    return $arr;
}


    /**
     * Initiate STK Push (processrequest).
     *
     * @param string $phone
     * @param int|float $amount
     * @param string $accountRef
     * @param string $callbackUrl
     * @param string $description
     * @return array
     */

public function stkPush(string $phone, $amount, string $accountRef, string $callbackUrl, string $description = 'Payment'): array
{
    $token = $this->getAccessToken();

    $timestamp = now()->format('YmdHis');
    $shortcode = env('MPESA_SHORTCODE');
    $passkey = env('MPESA_PASSKEY');

    if (!$shortcode || !$passkey) {
        throw new \Exception('MPESA_SHORTCODE or MPESA_PASSKEY not configured.');
    }

    $password = base64_encode($shortcode . $passkey . $timestamp);

    $body = [
        "BusinessShortCode" => $shortcode,
        "Password" => $password,
        "Timestamp" => $timestamp,
        "TransactionType" => "CustomerBuyGoodsOnline",
        "Amount" => (int)$amount,
        "PartyA" => $phone,
        "PartyB" => "6893997",
        "PhoneNumber" => $phone,
        "CallBackURL" => $callbackUrl,
        "AccountReference" => $accountRef,
        "TransactionDesc" => $description
    ];

    // Mask sensitive values for logs
    $maskedBody = $body;
    if (isset($maskedBody['Password'])) {
        $maskedBody['Password'] = substr($maskedBody['Password'], 0, 8) . '*';
    }
    $maskedToken = substr($token, 0, 8) . '*';

    Log::debug('mpesa.stk.request', [
        'url' => $this->base . '/mpesa/stkpush/v1/processrequest',
        'token' => $maskedToken,
        'body' => $maskedBody,
    ]);

    // optional: create a guzzle debug file for low-level trace
    $guzzleDebugPath = storage_path('logs/mpesa_guzzle_debug.log');
    $guzzleDebug = fopen($guzzleDebugPath, 'a');

    try {
        $resp = Http::withToken($token)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->withOptions(['debug' => $guzzleDebug, 'verify' => false, ]) // writes raw request/response to file
            ->acceptJson()
            ->post($this->base . '/mpesa/stkpush/v1/processrequest', $body);

        // log status and body
        Log::debug('mpesa.stk.response', [
            'status' => $resp->status(),
            'body' => $resp->body(),
        ]);

        if (!$resp->successful()) {
            // Provide full body in log, and throw for caller to catch
            Log::error('mpesa.stk.failed', [
                'status' => $resp->status(),
                'body' => $resp->body(),
            ]);
            throw new \Exception('Mpesa STK push failed: ' . $resp->body());
        }

        return $resp->json();
    } catch (\Throwable $e) {
        Log::error('mpesa.stk.exception', ['err' => $e->getMessage()]);
        throw $e;
    } finally {
        if (is_resource($guzzleDebug)) {
            fclose($guzzleDebug);
        }
    }
}

    /**
     * Initiate a B2C (Business to Customer) transaction.
     *
     * @param string $phone
     * @param int|float $amount
     * @param string $remarks
     * @param string $callbackUrl
     * @param int|string $commandID
     * @return array
     */
    public function b2cPayment(string $phone, $amount, string $remarks, string $callbackUrl, string $commandID = 'BusinessPayment'): array
    {
        $token = $this->getAccessToken();

        $securityCredential = 'YOUR_B2C_SECURITY_CREDENTIAL_HERE'; // Replace with the actual security credential
        $initiatorName = env('MPESA_B2C_INITIATOR_NAME');

        if (!$securityCredential || !$initiatorName) {
            throw new Exception('B2C credentials not configured.');
        }

        $body = [
            "InitiatorName" => $initiatorName,
            "SecurityCredential" => $securityCredential,
            "CommandID" => $commandID,
            "Amount" => (int)$amount,
            "PartyA" => env('MPESA_SHORTCODE'),
            "PartyB" => $phone,
            "Remarks" => $remarks,
            "QueueTimeOutURL" => $callbackUrl,
            "ResultURL" => $callbackUrl,
            "Occasion" => $remarks,
        ];

        $resp = Http::withToken($token)
            ->acceptJson()
            ->post($this->base . '/mpesa/b2c/v1/processrequest', $body);

        return $resp->json();
    }
}
