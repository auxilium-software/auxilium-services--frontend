<?php

namespace Auxilium\Services\DataExport\Pdf;

use Auxilium\Enumerators\AdditionalPropertySubject;
use Auxilium\ServiceInteractions\APIInteractions;
use Auxilium\Services\DataExport\Pdf\Builders\CasePdfBuilder;
use Auxilium\Utilities\AdditionalPropertyGroupingUtilities;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class PdfExportService
{
    private const string AUXLFS_CASE_FILE_PATTERN = '/^auxlfs:\/\/localhost\/case-file\/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/i';

    private static array $UserCache = [];


    public static function BuildCaseSummary(array $caseDetails, bool $includeInternalDetail): CasePdfBuilder
    {
        $caseId = (string)$caseDetails["id"];

        // clients get their full record, everyone else is only needed for a name.
        $clients = [];
        foreach($caseDetails["clients"] ?? [] as $clientId)
        {
            $clientId = (string)$clientId;
            $clients[] = self::fetchUser($clientId) ?? ["id" => $clientId, "unavailable" => true];
        }

        $userNames = [];
        foreach(self::referencedUserIds($caseDetails) as $userId)
        {
            $user = self::fetchUser($userId);
            if($user !== null && ($user["fullName"] ?? "") !== "")
            {
                $userNames[$userId] = $user["fullName"];
            }
        }

        $userGroups = AdditionalPropertyGroupingUtilities::GetGroups(AdditionalPropertySubject::USERS);
        $clientPropertySections = [];
        foreach($clients as $client)
        {
            if($client["unavailable"] ?? false)
            {
                continue;
            }

            $clientPropertySections[(string)$client["id"]] = AdditionalPropertyGroupingUtilities::BuildSections(
                groups: $userGroups,
                properties: array_values($client["additionalProperties"] ?? []),
                includeEmptyGroups: false,
            );
        }

        $casePropertySections = AdditionalPropertyGroupingUtilities::BuildSections(
            groups: AdditionalPropertyGroupingUtilities::GetGroups(AdditionalPropertySubject::CASES),
            properties: array_values($caseDetails["additionalProperties"] ?? []),
            includeEmptyGroups: false,
        );

        $builder = new CasePdfBuilder(
            caseDetails: $caseDetails,
            clients: $clients,
            userNames: $userNames,
            casePropertySections: $casePropertySections,
            clientPropertySections: $clientPropertySections,
            files: self::fetchCaseFiles($caseId, $caseDetails["files"] ?? []),
            includeInternalDetail: $includeInternalDetail,
            generatedAt: new DateTimeImmutable("now", new DateTimeZone("UTC")),
        );
        $builder->build();

        return $builder;
    }


    private static function referencedUserIds(array $caseDetails): array
    {
        $ids = [
            ...($caseDetails["clients"] ?? []),
            ...($caseDetails["workers"] ?? []),
            $caseDetails["createdBy"] ?? null,
            $caseDetails["lastUpdatedBy"] ?? null,
        ];

        foreach($caseDetails["todos"] ?? [] as $todo)
        {
            $ids[] = $todo["assigned_to"] ?? null;
        }

        foreach($caseDetails["timeline"] ?? [] as $entry)
        {
            $ids[] = $entry["affectedUserId"] ?? null;
            $ids[] = $entry["actorUserId"] ?? null;
        }

        return array_filter($ids, static fn($id) => $id !== null && $id !== "")
                |> (static fn($x) => array_map("strval", $x))
                |> array_unique(...)
                |> array_values(...);
    }


    private static function fetchUser(string $userId): ?array
    {
        if(array_key_exists($userId, self::$UserCache))
        {
            return self::$UserCache[$userId];
        }

        $response = APIInteractions::Get(endpoint: "/api/v3/users/" . rawurlencode($userId));

        $user = match(true)
        {
            $response->StatusCode === 200 && is_array($response->Payload) => $response->Payload,
            in_array($response->StatusCode, [403, 404], true)            => null,
            default => throw new RuntimeException(
                "Could not retrieve user {$userId} for PDF export (HTTP {$response->StatusCode})."
            ),
        };

        return self::$UserCache[$userId] = $user;
    }


    private static function fetchCaseFiles(string $caseId, array $fileUrls): array
    {
        $files = [];

        foreach($fileUrls as $fileUrl)
        {
            if(!preg_match(self::AUXLFS_CASE_FILE_PATTERN, (string)$fileUrl, $matches))
            {
                continue;
            }

            $response = APIInteractions::Get(
                endpoint: "/api/v3/cases/" . rawurlencode($caseId) . "/files/" . rawurlencode($matches[1])
            );

            $files[] = $response->StatusCode === 200 && is_array($response->Payload)
                ? $response->Payload
                : ["id" => $matches[1]];
        }

        usort(
            $files,
            static fn(array $a, array $b) => strcmp((string)($a["createdAt"] ?? ""), (string)($b["createdAt"] ?? ""))
        );

        return $files;
    }
}
