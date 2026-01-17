<?php

namespace App\Providers;

use Google\Client;
use Google\Service\Gmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Swift_Mailer;
use Swift_Message; // Remove this line if not using Swift_Message directly

class GmailMailServiceProvider extends ServiceProvider
{
    public function register() {}

    public function boot()
    {
        Mail::extend('gmail', function ($app) {
            return new class {
                public function send($view, array $data = [], $callback = null)
                {
                    $client = new Client();
                    $client->setClientId(env('GOOGLE_CLIENT_ID'));
                    $client->setClientSecret(env('GOOGLE_CLIENT_SECRET'));
                    $client->setRedirectUri(env('GOOGLE_REDIRECT_URI'));
                    $client->setAccessToken([
                        'access_token' => '', // Not needed for sending
                        'refresh_token' => env('GOOGLE_REFRESH_TOKEN'),
                        'expires_in' => 3600,
                        'created' => time(),
                    ]);
                    $client->addScope(Gmail::GMAIL_SEND);
                    $client->setAccessType('offline');
                   

                    $service = new Gmail($client);

                    // Build the message
                    $message = new Swift_Message();
                    $message->setFrom([config('mail.from.address') => config('mail.from.name')]);
                    
                    if ($callback) {
                        $callback($message);
                    }

                    // Encode email for Gmail API
                    $rawMessage = base64_encode($message->toString());
                    $rawMessage = str_replace(['+', '/', '='], ['-', '_', ''], $rawMessage);

                    $msg = new Gmail\Message();
                    $msg->setRaw($rawMessage);

                    return $service->users_messages->send('me', $msg);
                }
            };
        });
    }
}

