<?php

use Auxilium\Enumerators\CookieKey;
use Auxilium\SessionHandling\CookieHandling;
use Auxilium\Utilities\ConfigurationUtilities;
use Auxilium\Utilities\NavigationUtilities;

require_once __DIR__ . '/../vendor/autoload.php';


$accessToken  = CookieHandling::GetCookieValue(CookieKey::ACCESS_TOKEN);
$refreshToken = CookieHandling::GetCookieValue(CookieKey::REFRESH_TOKEN);

if ($accessToken !== '' || $refreshToken !== '')
{
    try
    {
        $config = ConfigurationUtilities::GetUserConfiguration();

        $headers = [
            'Content-Type: application/json',
            'X-Forwarded-For: ' . $_SERVER['REMOTE_ADDR'],
        ];
        if ($accessToken !== '')
        {
            $headers[] = 'Authorization: Bearer ' . $accessToken;
        }

        $body = $refreshToken !== ''
            ? ['refreshToken' => $refreshToken]
            : new stdClass();

        $ch = curl_init($config['API']['PrimarilyAvailableAt'] . '/api/v3/authentication/logout');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        if (($config['Development']['PHPAcceptSelfSignedCertificatesForAPI'] ?? false) === true)
        {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        }

        $result = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($result === false || $statusCode >= 400)
        {
            error_log('[logout] API logout failed (HTTP ' . $statusCode . '): ' . ($result === false ? curl_error($ch) : 'see API logs'));
        }
    }
    catch (Throwable $e)
    {
        error_log('[logout] API logout failed: ' . $e->getMessage());
    }
}

CookieHandling::DeleteCookie(targetCookie: CookieKey::ACCESS_TOKEN);
CookieHandling::DeleteCookie(targetCookie: CookieKey::REFRESH_TOKEN);

NavigationUtilities::Redirect(target: '/login');
