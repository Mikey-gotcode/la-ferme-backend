<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GoogleToken;
use Google\Service\Gmail;

class GoogleAuthController extends Controller
{
    public function redirectToGoogle()
    {
        $client = new \Google_Client();
        $client->setAuthConfig(config_path('google.json'));
        $client->setRedirectUri(route('google.callback'));
        $client->addScope(Gmail::MAIL_GOOGLE_COM);

        return redirect()->away($client->createAuthUrl());
    }

    public function handleGoogleCallback(Request $request)
    {
        $client = new \Google_Client();
        $client->setAuthConfig(config_path('google.json'));
        $client->setRedirectUri(route('google.callback'));
        $client->addScope(Gmail::MAIL_GOOGLE_COM);

        $token = $client->fetchAccessTokenWithAuthCode($request->code);

        GoogleToken::updateOrCreate(
            ['id' => 1], // keep only one record
            [
                'access_token'     => $token['access_token'],
                'refresh_token'    => $token['refresh_token'] ?? null,
                'expires_in'       => $token['expires_in'],
                'created_at_token' => now(),
            ]
        );

        return redirect()->route('dashboard')->with('success', 'Google connected successfully!');
    }
}

