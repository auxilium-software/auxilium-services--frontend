<?php

use Auxilium\Enumerators\AdditionalPropertySubject;
use Auxilium\ServiceInteractions\APIInteractions;
use Auxilium\TwigHandling\PageBuilder;
use Auxilium\Utilities\AdditionalPropertyGroupingUtilities;
use Auxilium\Utilities\SecurityUtilities;
use Auxilium\Utilities\URIParsingUtilities;

require_once __DIR__ . '/../vendor/autoload.php';

function GetCasesInvolvingUser(string $endpoint, array $parameters, string $userId, array $membershipKeys): array
{
    $response = APIInteractions::Get(
        endpoint: $endpoint,
        parameters: [
            'page'      => 1,
            'pageSize'  => 100,
            'sortBy'    => 'updatedAt',
            'sortOrder' => 'desc',
            ...$parameters,
        ],
    );

    if ($response->StatusCode !== 200 || !is_array($response->Payload['cases'] ?? null))
    {
        return [];
    }

    $userId = strtolower($userId);

    return array_values(array_filter(
        $response->Payload['cases'],
        static function ($case) use ($userId, $membershipKeys): bool
        {
            if (!is_array($case))
            {
                return false;
            }

            foreach ($membershipKeys as $key)
            {
                if (in_array($userId, array_map('strtolower', $case[$key] ?? []), true))
                {
                    return true;
                }
            }

            return false;
        }
        ));
}

try
{
    SecurityUtilities::RequireLogin();

    $userId = URIParsingUtilities::GetUUIDFromURI(index: 0);

    $userResponse = APIInteractions::Get(
        endpoint: '/api/v3/users/' . $userId,
    );

    if ($userResponse->StatusCode === 404)
    {
        PageBuilder::Render404();
    }

    $userData = $userResponse->Payload;

    $properties = is_array($userData['additionalProperties'] ?? null) ? $userData['additionalProperties'] : [];
    $propertyGroups = AdditionalPropertyGroupingUtilities::GetGroups(AdditionalPropertySubject::USERS);

    if (SecurityUtilities::IsStaff())
    {
        PageBuilder::Render(
            template: '/VirtualPages/UserOverviewPage/CaseWorker.html.twig',
            variables: [
                "UserDetails" => $userData,
                "ClientCases" => GetCasesInvolvingUser(
                    endpoint: '/api/v3/cases',
                    parameters: ['clientId' => $userId],
                    userId: $userId,
                    membershipKeys: ['clients'],
                ),
                "CanCreateCases" => SecurityUtilities::CanCreateCases(),
                "PropertySections" => AdditionalPropertyGroupingUtilities::BuildSections(
                    groups: $propertyGroups,
                    properties: $properties,
                    includeEmptyGroups: true
                ),
            ]
        );
    }

    PageBuilder::Render(
        template: '/VirtualPages/UserOverviewPage/Client.html.twig',
        variables: [
            "UserDetails" => $userData,
            "SharedCases" => GetCasesInvolvingUser(
                endpoint: '/api/v3/cases/mine',
                parameters: [],
                userId: $userId,
                membershipKeys: ['clients', 'workers'],
            ),
            "PropertySections" => AdditionalPropertyGroupingUtilities::BuildSections(
                groups: $propertyGroups,
                properties: $properties,
                includeEmptyGroups: false
            ),
        ]
    );
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
