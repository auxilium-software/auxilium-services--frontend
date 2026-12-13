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

    if ($response->StatusCode === 404)
    {
        http_response_code(404);
        PageBuilder::Render(
            template: '/VirtualPages/AdminConsolePlaceholderPage.html.twig',
            variables: AdminConsoleUtilities::GrabVariablesToPassIntoTwig()
        );
        return;
    }
    if ($response->StatusCode !== 200 || !is_array($response->Payload))
    {
        throw new RuntimeException("Failed to load case {$caseId} (API returned {$response->StatusCode})");
    }

    PageBuilder::Render(
        template: '/VirtualPages/AdminConsoleCaseOverviewPage.html.twig',
        variables: [
            ...AdminConsoleUtilities::GrabVariablesToPassIntoTwig(),
            'CaseID' => $caseId,
            'CaseDetails' => $response->Payload,
        ]
    );
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
