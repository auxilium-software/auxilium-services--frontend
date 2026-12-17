<?php

use Auxilium\ServiceInteractions\APIInteractions;
use Auxilium\TwigHandling\PageBuilder;
use Auxilium\Utilities\AdminConsoleUtilities;
use Auxilium\Utilities\SecurityUtilities;
use Auxilium\Utilities\URIParsingUtilities;

require_once __DIR__ . '/../vendor/autoload.php';


try
{
    SecurityUtilities::RequireAdmin();

    $caseId = URIParsingUtilities::GetUUIDFromURI(index: 0);

    $response = APIInteractions::Get(
        endpoint: '/api/v3/cases/' . $caseId,
    );

    $pendingDeletion = null;
    if ($response->StatusCode === 404)
    {
        $pendingResponse = APIInteractions::Get(
            endpoint: '/api/v3/cases/' . $caseId . '/deletion',
        );

        if ($pendingResponse->StatusCode !== 200 || !is_array($pendingResponse->Payload))
        {
            http_response_code(404);
            PageBuilder::Render(
                template: '/VirtualPages/AdminConsolePlaceholderPage.html.twig',
                variables: AdminConsoleUtilities::GrabVariablesToPassIntoTwig()
            );
        }

        $pendingDeletion = $pendingResponse->Payload;
    }
    else if ($response->StatusCode !== 200 || !is_array($response->Payload))
    {
        throw new RuntimeException("Failed to load case {$caseId} (API returned {$response->StatusCode})");
    }

    PageBuilder::Render(
        template: '/VirtualPages/AdminConsoleCaseOverviewPage.html.twig',
        variables: [
            ...AdminConsoleUtilities::GrabVariablesToPassIntoTwig(),
            'CaseID' => $caseId,
            'CaseDetails' => $pendingDeletion ?? $response->Payload,
            'PendingDeletion' => $pendingDeletion,
        ]
    );
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
