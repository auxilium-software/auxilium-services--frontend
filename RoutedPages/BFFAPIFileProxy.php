<?php

use Auxilium\Enumerators\CookieKey;
use Auxilium\SessionHandling\CookieHandling;
use Auxilium\Utilities\ConfigurationUtilities;
use Auxilium\Utilities\UUIDUtilities;

require_once __DIR__ . '/../vendor/autoload.php';

$prefix = '/API/BFFAPIFileProxy';
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path   = substr($uri, strlen($prefix));
$method = $_SERVER['REQUEST_METHOD'];

function fileProxyFail(int $statusCode, string $error): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json');
    header('Cache-Control: private, no-store');
    echo json_encode(['error' => $error], JSON_THROW_ON_ERROR);
    exit();
}


// ==================================================
// ROUTE ALLOW-LIST

$uuid = UUIDUtilities::$Regex;

$allowedRoutes = [
    'POST' => "#^/api/v3/(cases|users)/{$uuid}/files$#",
];

if (!isset($allowedRoutes[$method]) || preg_match($allowedRoutes[$method], $path) !== 1)
{
    fileProxyFail(403, 'Forbidden proxy path');
}


// ==================================================
// AUTH

$accessToken = CookieHandling::GetCookieValue(CookieKey::ACCESS_TOKEN);
if ($accessToken === '')
{
    fileProxyFail(401, 'Unauthorized');
}


// ==================================================
// REQUEST

$apiBase = ConfigurationUtilities::GetUserConfiguration()['API']['PrimarilyAvailableAt'];
$ch = curl_init($apiBase . $path);

$headers = [
    'Authorization: Bearer ' . $accessToken,
    // always the address this server saw - never a value the browser supplied
    'X-Forwarded-For: ' . $_SERVER['REMOTE_ADDR'],
];

if ($method === 'POST')
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (!str_contains($contentType, 'multipart/form-data'))
    {
        fileProxyFail(415, 'Uploads must be multipart/form-data');
    }

    $postFields = [];
    foreach ($_POST as $fieldName => $value)
    {
        if (is_string($value))
        {
            $postFields[$fieldName] = $value;
        }
    }

    foreach ($_FILES as $fieldName => $file)
    {
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)
        {
            fileProxyFail(400, 'Upload failed');
        }

        $postFields[$fieldName] = new CURLFile(
            $file['tmp_name'],
            $file['type'],
            $file['name']
        );
    }

    curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
}

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => true,
    CURLOPT_HTTPHEADER     => $headers,
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_FOLLOWLOCATION => false,
]);

if (ConfigurationUtilities::GetUserConfiguration()['Development']['PHPAcceptSelfSignedCertificatesForAPI'] === true)
{
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
}

$response = curl_exec($ch);

if ($response === false)
{
    error_log('[BFFAPIFileProxy] upstream request failed: ' . curl_error($ch));
    fileProxyFail(502, 'Upstream request failed');
}


// ==================================================
// RESPONSE

$statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);

$responseHeaders = substr($response, 0, $headerSize);
$responseBody    = substr($response, $headerSize);

http_response_code($statusCode);

$forwardedHeaders = [
    'content-type',
    'content-disposition',
    'content-length',
    'cache-control',
];

foreach (explode("\r\n", $responseHeaders) as $line)
{
    $name = strtolower(trim(explode(':', $line, 2)[0]));
    if (in_array($name, $forwardedHeaders, true))
    {
        header($line, true);
    }
}

header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox", false);

echo $responseBody;
