<?php

namespace App\Services;

use Google\Client;
use Google\Service\Gmail;

class GmailService
{
    protected $client;
    protected $gmail;

    public function __construct($accessToken, $refreshToken)
    {
        $this->client = new Client();
        $this->client->setClientId(config('services.google.client_id'));
        $this->client->setClientSecret(config('services.google.client_secret'));
        $this->client->setRedirectUri(config('services.google.redirect'));
        $this->client->addScope(Gmail::GMAIL_SEND);

        $this->client->setAccessToken([
            'access_token'  => $accessToken,
            'refresh_token' => $refreshToken,
        ]);

        // Refresh if expired
        if ($this->client->isAccessTokenExpired()) {
            $this->client->fetchAccessTokenWithRefreshToken($refreshToken);
        }

        $this->gmail = new Gmail($this->client);
    }

    public function sendEmail($to, $subject, $bodyHtml)
    {
        $message = new \Google\Service\Gmail\Message();

        $rawMessageString = "To: $to\r\n";
        $rawMessageString .= "Subject: $subject\r\n";
        $rawMessageString .= "MIME-Version: 1.0\r\n";
        $rawMessageString .= "Content-Type: text/html; charset=utf-8\r\n\r\n";
        $rawMessageString .= $bodyHtml;

        $rawMessage = rtrim(strtr(base64_encode($rawMessageString), '+/', '-_'), '=');
        $message->setRaw($rawMessage);

        return $this->gmail->users_messages->send("me", $message);
    }
}
