<?php

use Auxilium\Enumerators\AdditionalPropertySubject;
use Auxilium\ServiceInteractions\APIInteractions;
use Auxilium\TwigHandling\PageBuilder;
use Auxilium\Utilities\AdditionalPropertyGroupingUtilities;
use Auxilium\Utilities\SecurityUtilities;
use Auxilium\Utilities\URIParsingUtilities;

require_once __DIR__ . '/../vendor/autoload.php';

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

    $casesResponse = APIInteractions::Get(
        endpoint: '/api/v3/cases',
        parameters: [
            'clientId'  => $userId,
            'page'      => 1,
            'pageSize'  => 100,
            'sortBy'    => 'updatedAt',
            'sortOrder' => 'desc',
        ],
    );

    $clientCases = [];
    if ($casesResponse->StatusCode === 200 && is_array($casesResponse->Payload['cases'] ?? null))
    {
        $clientCases = array_values(array_filter(
            $casesResponse->Payload['cases'],
            static fn($case) => is_array($case)
                && in_array(strtolower($userId), array_map('strtolower', $case['clients'] ?? []), true)
        ));
    }

    PageBuilder::Render(
        template: '/VirtualPages/UserOverviewPage/CaseWorker.html.twig',
        variables: [
            "UserDetails" => $userData,
            "ClientCases" => $clientCases,
            "CanCreateCases" => SecurityUtilities::CanCreateCases(),
            "PropertySections" => AdditionalPropertyGroupingUtilities::BuildSections(
                groups: AdditionalPropertyGroupingUtilities::GetGroups(AdditionalPropertySubject::USERS),
                properties: $properties,
                includeEmptyGroups: true
            ),
        ]
    );
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
