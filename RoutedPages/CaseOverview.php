<?php

use Auxilium\Enumerators\AdditionalPropertySubject;
use Auxilium\Enumerators\CaseCapability;
use Auxilium\Enumerators\CaseOverviewViewMode;
use Auxilium\Enumerators\QueryParamKey;
use Auxilium\ServiceInteractions\APIInteractions;
use Auxilium\TwigHandling\PageBuilder;
use Auxilium\Utilities\AdditionalPropertyGroupingUtilities;
use Auxilium\Utilities\ClientCaseViewUtilities;
use Auxilium\Utilities\EmailParsingUtilities;
use Auxilium\Utilities\SecurityUtilities;
use Auxilium\Utilities\URIParsingUtilities;

require_once __DIR__ . '/../vendor/autoload.php';

function GetCaseFiles(string $caseId, array $fileUrls): array
{
    $listResponse = APIInteractions::Get(endpoint: "/api/v3/cases/{$caseId}/files");
    if ($listResponse->StatusCode === 200 && is_array($listResponse->Payload) && array_is_list($listResponse->Payload))
    {
        return $listResponse->Payload;
    }

    $files = [];
    foreach ($fileUrls as $fileUrl)
    {
        if (!preg_match('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', $fileUrl, $matches))
        {
            continue;
        }

        $fileResponse = APIInteractions::Get(endpoint: "/api/v3/cases/{$caseId}/files/{$matches[0]}");
        if ($fileResponse->StatusCode === 200 && is_array($fileResponse->Payload))
        {
            $files[] = $fileResponse->Payload;
        }
    }

    usort($files, static fn(array $a, array $b) => strcmp($b['createdAt'] ?? '', $a['createdAt'] ?? ''));

    return $files;
}

function GetCaseClients(array $clientIds, array $userPropertyGroups): array
{
    $clients = [];
    foreach ($clientIds as $clientId)
    {
        $userResponse = APIInteractions::Get(endpoint: '/api/v3/users/' . $clientId);

        if ($userResponse->StatusCode !== 200 || !is_array($userResponse->Payload))
        {
            $clients[] = ['User' => ['id' => $clientId], 'PropertySections' => [], 'Unavailable' => true];
            continue;
        }

        $properties = is_array($userResponse->Payload['additionalProperties'] ?? null)
            ? $userResponse->Payload['additionalProperties']
            : [];

        $clients[] = [
            'User' => $userResponse->Payload,
            'PropertySections' => AdditionalPropertyGroupingUtilities::BuildSections(
                groups: $userPropertyGroups,
                properties: $properties,
                includeEmptyGroups: false
            ),
            'Unavailable' => false,
        ];
    }

    return $clients;
}

function SplitCaseFiles(array $files): array
{
    $documentFiles = [];
    $emailFiles = [];
    foreach ($files as $file)
    {
        if (EmailParsingUtilities::IsEmailFile($file['contentType'] ?? null, $file['filename'] ?? null))
        {
            $emailFiles[] = $file;
        }
        else
        {
            $documentFiles[] = $file;
        }
    }

    return [$documentFiles, $emailFiles];
}

try
{

    SecurityUtilities::RequireLogin();

    $caseId = URIParsingUtilities::GetUUIDFromURI(index: 0);

    $response = APIInteractions::Get(
        endpoint: '/api/v3/cases/' . $caseId,
    );

    $caseData = $response->Payload;

    if ($response->StatusCode === 404)
    {
        PageBuilder::Render404();
    }
    if ($response->StatusCode !== 200)
    {
        die;
    }

    $propertyGroups = AdditionalPropertyGroupingUtilities::GetGroups(AdditionalPropertySubject::CASES);

    $isCaseWorkerView = SecurityUtilities::IsAdmin()
        || in_array(needle: SecurityUtilities::GetUserId(), haystack: $caseData['workers'] ?? [], strict: true);

    $isClientPreview = $isCaseWorkerView
        && CaseOverviewViewMode::tryFrom($_GET[QueryParamKey::VIEW->value] ?? '') === CaseOverviewViewMode::CLIENT;

    if ($isCaseWorkerView && !$isClientPreview)
    {
        $properties = is_array($caseData['additionalProperties'] ?? null) ? $caseData['additionalProperties'] : [];
        [$documentFiles, $emailFiles] = SplitCaseFiles(GetCaseFiles($caseId, $caseData['files'] ?? []));

        PageBuilder::Render(
            template: '/VirtualPages/CaseOverviewPage/CaseWorker.html.twig',
            variables: [
                "is_admin" => SecurityUtilities::IsAdmin(),
                "CaseID" => $caseId,
                "CaseDetails" => $caseData,
                "PropertySections" => AdditionalPropertyGroupingUtilities::BuildSections(
                    groups: $propertyGroups,
                    properties: $properties,
                    includeEmptyGroups: true
                ),
                "Clients" => GetCaseClients(
                    clientIds: $caseData['clients'] ?? [],
                    userPropertyGroups: AdditionalPropertyGroupingUtilities::GetGroups(AdditionalPropertySubject::USERS),
                ),
                "DocumentFiles" => $documentFiles,
                "EmailFiles" => $emailFiles,
            ]
        );
    }

    if ($isClientPreview)
    {
        $clientCapabilities = ClientCaseViewUtilities::GetClientCapabilities();
        $caseData = ClientCaseViewUtilities::RedactCase($caseData, $clientCapabilities);
    }

    $properties = is_array($caseData['additionalProperties'] ?? null) ? $caseData['additionalProperties'] : [];
    [$documentFiles, $emailFiles] = SplitCaseFiles(
        ($isClientPreview && !ClientCaseViewUtilities::Has($clientCapabilities, CaseCapability::VIEW_FILES))
            ? []
            : GetCaseFiles($caseId, $caseData['files'] ?? [])
    );

    PageBuilder::Render(
        template: '/VirtualPages/CaseOverviewPage/Client.html.twig',
        variables: [
            "is_admin" => SecurityUtilities::IsAdmin(),
            "CaseID" => $caseId,
            "CaseDetails" => $caseData,
            "PropertySections" => AdditionalPropertyGroupingUtilities::BuildSections(
                groups: $propertyGroups,
                properties: $properties,
                includeEmptyGroups: false
            ),
            "DocumentFiles" => $documentFiles,
            "EmailFiles" => $emailFiles,
            "ClientPreview" => $isClientPreview,
        ]
    );
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
