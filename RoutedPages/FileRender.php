<?php

use Auxilium\TwigHandling\PageBuilder;
use Auxilium\Utilities\FileRouteUtilities;
use Auxilium\Utilities\SecurityUtilities;
use Auxilium\Utilities\URIParsingUtilities;

require_once __DIR__ . '/../vendor/autoload.php';

try
{
    SecurityUtilities::RequireLogin();

    $parentType = FileRouteUtilities::GetParentType();
    $parentId = URIParsingUtilities::GetUUIDFromURI(index: 0);
    $fileId = URIParsingUtilities::GetUUIDFromURI(index: 1);

    if ($parentType === null || $parentId === null || $fileId === null)
    {
        PageBuilder::Render404();
    }

    $isDownload = str_ends_with(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/download');

    $response = FileRouteUtilities::GetContent($parentType, $parentId, $fileId);

    if ($response->StatusCode !== 200)
    {
        if ($response->StatusCode === 404)
        {
            PageBuilder::Render404();
        }

        http_response_code($response->StatusCode);
        echo is_string($response->Payload) ? htmlspecialchars($response->Payload) : '';
        die();
    }

    $header = static function (string $name) use ($response): ?string
    {
        $value = $response->Headers[$name] ?? null;
        return is_array($value) ? ($value[0] ?? null) : $value;
    };

    $contentType = $header('content-type') ?? 'application/octet-stream';

    if ($isDownload)
    {
        $filename = 'download';
        if (preg_match('/filename\*=UTF-8\'\'([^;]+)/i', $header('content-disposition') ?? '', $matches))
        {
            $filename = rawurldecode($matches[1]);
        }
        elseif (preg_match('/filename="?([^";]+)"?/i', $header('content-disposition') ?? '', $matches))
        {
            $filename = $matches[1];
        }

        FileRouteUtilities::SendAsDownload($response->Payload, $filename, $contentType);
    }

    http_response_code(200);

    header('Content-Type: ' . $contentType);
    header('Content-Length: ' . strlen($response->Payload));
    header('X-Content-Type-Options: nosniff');

    foreach (['content-disposition', 'cache-control'] as $headerName)
    {
        $value = $header($headerName);
        if ($value !== null)
        {
            header("{$headerName}: {$value}");
        }
    }

    $csp = $header('content-security-policy');
    if ($csp !== null && !str_starts_with(strtolower($contentType), 'application/pdf'))
    {
        header("content-security-policy: {$csp}");
    }

    echo $response->Payload;
    die();
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
