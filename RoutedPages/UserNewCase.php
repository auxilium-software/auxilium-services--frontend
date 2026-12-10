<?php

use Auxilium\ServiceInteractions\APIInteractions;
use Auxilium\TwigHandling\PageBuilder;
use Auxilium\Utilities\CacheUtilities;
use Auxilium\Utilities\NavigationUtilities;
use Auxilium\Utilities\SecurityUtilities;
use Auxilium\Utilities\URIParsingUtilities;

require_once __DIR__ . '/../vendor/autoload.php';

try
{
    SecurityUtilities::RequireLogin();

    if(!SecurityUtilities::CanCreateCases())
    {
        PageBuilder::Render(
            template: '/ErrorPages/InsufficientPermissionsErrorPage.html.twig',
            variables: [
                "RequiredPermissions" => [
                    "Case Worker",
                ],
            ],
            useAuth: false,
        );
    }

    $userId = URIParsingUtilities::GetUUIDFromURI(index: 0);

    $userResponse = APIInteractions::Get(endpoint: '/api/v3/users/' . $userId);

    if($userResponse->StatusCode === 404 || $userResponse->StatusCode === 403)
    {
        PageBuilder::Render404();
    }
    if($userResponse->StatusCode !== 200 || !is_array($userResponse->Payload))
    {
        throw new RuntimeException("Could not retrieve user {$userId} to open a case for (HTTP {$userResponse->StatusCode}).");
    }

    $formInstanceID = CacheUtilities::CreateNewForm(
        formSpecName: 'NewCaseForClient',
        requireAuth: true,
        parameters: [
            'client_user_id' => $userResponse->Payload['id'],
            'client_name'    => $userResponse->Payload['fullName'] ?? null,
        ],
    );

    NavigationUtilities::Redirect(target: "/form/$formInstanceID");
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
