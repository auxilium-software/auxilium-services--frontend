<?php

use Auxilium\Utilities\EmailParsingUtilities;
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
        FileRouteUtilities::SendJson(404, ['detail' => 'File not found']);
    }

    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $attachmentIndex = preg_match('#/email/attachments/(\d+)$#', $path, $matches) ? (int)$matches[1] : null;

    $response = FileRouteUtilities::GetContent($parentType, $parentId, $fileId);

    if ($response->StatusCode !== 200 || !is_string($response->Payload))
    {
        FileRouteUtilities::SendJson(
            $response->StatusCode >= 400 ? $response->StatusCode : 502,
            ['detail' => 'Could not load the email file']
        );
    }

    $message = EmailParsingUtilities::Parse($response->Payload);

    if ($attachmentIndex !== null)
    {
        $attachment = EmailParsingUtilities::GetAttachment($message, $attachmentIndex);

        if ($attachment === null)
        {
            FileRouteUtilities::SendJson(404, ['detail' => 'Attachment not found']);
        }

        FileRouteUtilities::SendAsDownload($attachment['content'], $attachment['filename'], $attachment['contentType']);
    }

    FileRouteUtilities::SendJson(200, EmailParsingUtilities::ToDisplayArray($message));
}
catch(Throwable $e)
{
    error_log('Failed to parse email file: ' . $e->getMessage());
    FileRouteUtilities::SendJson(500, ['detail' => 'Could not read this email']);
}
