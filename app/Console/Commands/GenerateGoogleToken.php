<?php

namespace App\Console\Commands;

use Google\Client;
use Illuminate\Console\Command;

class GenerateGoogleToken extends Command
{
    protected $signature = 'google:token';
    protected $description = 'Generate Google OAuth refresh token';

    public function handle()
    {
        $client = new Client();
        $client->setClientId(env('GOOGLE_CLIENT_ID'));
        $client->setClientSecret(env('GOOGLE_CLIENT_SECRET'));
        $client->setRedirectUri(env('GOOGLE_REDIRECT_URI'));
        $client->addScope('https://www.googleapis.com/auth/gmail.send');
        $client->setAccessType('offline'); // 👈 ensures refresh_token is returned
        $client->setPrompt('consent');

        $authUrl = $client->createAuthUrl();

        $this->info("Open this URL in your browser:\n$authUrl");

        $this->info("\nAfter granting access, paste the 'code' query param here:");
        $authCode = trim(fgets(STDIN));

        $token = $client->fetchAccessTokenWithAuthCode($authCode);

        if (isset($token['refresh_token'])) {
            $this->info("✅ Refresh token:\n" . $token['refresh_token']);
        } else {
            $this->error("No refresh token received. Try removing app permissions in Google Account and retry.");
        }

        return 0;
    }
}
