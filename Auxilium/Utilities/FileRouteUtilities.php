<?php

namespace Auxilium\Utilities;

use Auxilium\DataClasses\APIResponsePayload;
use Auxilium\ServiceInteractions\APIInteractions;
use JetBrains\PhpStorm\NoReturn;

final class FileRouteUtilities
{
    public static function GetParentType(): ?string
    {
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
        $parentType = explode('/', $path)[1] ?? '';

        return in_array($parentType, ['cases', 'users'], true) ? $parentType : null;
    }

    public static function GetMetadata(string $parentType, string $parentId, string $fileId): APIResponsePayload
    {
        return APIInteractions::Get(
            endpoint: "/api/v3/{$parentType}/{$parentId}/files/{$fileId}",
        );
    }

    public static function GetContent(string $parentType, string $parentId, string $fileId): APIResponsePayload
    {
        return APIInteractions::GetRaw(
            endpoint: "/api/v3/{$parentType}/{$parentId}/files/{$fileId}/render",
        );
    }

    public static function ContentDisposition(string $disposition, string $filename): string
    {
        $filename = basename(str_replace('\\', '/', $filename));
        $asciiFallback = preg_replace('/[^A-Za-z0-9._ -]/', '_', $filename) ?: 'download';

        return sprintf(
            '%s; filename="%s"; filename*=UTF-8\'\'%s',
            $disposition,
            $asciiFallback,
            rawurlencode($filename)
        );
    }

    #[NoReturn]
    public static function SendAsDownload(string $content, string $filename, string $contentType): void
    {
        http_response_code(200);
        header('Content-Type: ' . ($contentType !== '' ? $contentType : 'application/octet-stream'));
        header('Content-Length: ' . strlen($content));
        header('Content-Disposition: ' . self::ContentDisposition('attachment', $filename));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');

        echo $content;
        exit();
    }

    #[NoReturn]
    public static function SendJson(int $statusCode, array $payload): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');

        echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit();
    }
}
