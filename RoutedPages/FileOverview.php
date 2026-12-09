<?php

use Auxilium\ServiceInteractions\APIInteractions;
use Auxilium\TwigHandling\PageBuilder;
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
        PageBuilder::Render404();
    }

    $metadataResponse = FileRouteUtilities::GetMetadata($parentType, $parentId, $fileId);

    if ($metadataResponse->StatusCode === 404)
    {
        PageBuilder::Render404();
    }
    if ($metadataResponse->StatusCode !== 200 || !is_array($metadataResponse->Payload))
    {
        PageBuilder::Render(
            template: '/ErrorPages/InsufficientPermissionsErrorPage.html.twig',
            variables: ['RequiredPermissions' => ['View files']],
        );
    }

    $fileData = $metadataResponse->Payload;

    $parentName = null;
    $parentResponse = APIInteractions::Get(endpoint: "/api/v3/{$parentType}/{$parentId}");
    if ($parentResponse->StatusCode === 200 && is_array($parentResponse->Payload))
    {
        $parentName = $parentType === 'cases'
            ? ($parentResponse->Payload['title'] ?? null)
            : ($parentResponse->Payload['fullName'] ?? null);
    }

    $email = null;
    $emailError = false;
    if (EmailParsingUtilities::IsEmailFile($fileData['contentType'] ?? null, $fileData['filename'] ?? null))
    {
        try
        {
            $contentResponse = FileRouteUtilities::GetContent($parentType, $parentId, $fileId);

            if ($contentResponse->StatusCode === 200 && is_string($contentResponse->Payload))
            {
                $email = EmailParsingUtilities::ToDisplayArray(
                    EmailParsingUtilities::Parse($contentResponse->Payload)
                );
            }
            else
            {
                $emailError = true;
            }
        }
        catch (Throwable $parseException)
        {
            error_log('Failed to parse email file ' . $fileId . ': ' . $parseException->getMessage());
            $emailError = true;
        }
    }

    PageBuilder::Render(
        template: '/VirtualPages/FileOverviewPage.html.twig',
        variables: [
            "is_admin" => SecurityUtilities::IsAdmin(),
            "ParentType" => $parentType,
            "ParentId" => $parentId,
            "ParentName" => $parentName,
            "FileDetails" => $fileData,
            "FileBaseUrl" => "/{$parentType}/{$parentId}/files/{$fileId}",
            "Email" => $email,
            "EmailError" => $emailError,
        ]
    );
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
