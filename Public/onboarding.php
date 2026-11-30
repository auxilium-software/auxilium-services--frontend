<?php

use Auxilium\Enumerators\SessionKey;
use Auxilium\ServiceInteractions\APIInteractions;
use Auxilium\TwigHandling\PageBuilder;
use Auxilium\Utilities\CacheUtilities;
use Auxilium\Utilities\JWTUtilities;
use Auxilium\Utilities\NavigationUtilities;
use Auxilium\Utilities\SecurityUtilities;
use Auxilium\Utilities\SessionUtilities;

require_once __DIR__ . '/../vendor/autoload.php';

try
{
    SecurityUtilities::RequireLogin();

    if(!SecurityUtilities::NeedsOnboarding())
    {
        NavigationUtilities::Redirect(target: '/dashboard');
    }

    $currentUserID = JWTUtilities::GetJwtInfo()->Sub;

    $existingFormInstanceID = SessionUtilities::Get(key: SessionKey::ONBOARDING_FORM_INSTANCE);
    if(
        is_string($existingFormInstanceID)
        && CacheUtilities::DoesFormExistYet(formInstanceID: $existingFormInstanceID)
        && (CacheUtilities::GetFormData($existingFormInstanceID)['UserID'] ?? null) === $currentUserID
    )
    {
        NavigationUtilities::Redirect(target: "/form/$existingFormInstanceID");
    }

    $formInstanceID = CacheUtilities::CreateNewForm(
        formSpecName: 'ClientOnboarding',
        requireAuth: true,
    );

    $cases = APIInteractions::Get(
        endpoint: '/api/v3/cases/mine',
        parameters: ['page' => 1, 'pageSize' => 1, 'sortBy' => 'createdAt', 'sortOrder' => 'asc'],
    )->Payload['cases'] ?? [];

    if(!empty($cases[0]['id']))
    {
        CacheUtilities::SetFormData(formInstanceID: $formInstanceID, key: 'case_id', value: $cases[0]['id']);
    }

    SessionUtilities::Set(key: SessionKey::ONBOARDING_FORM_INSTANCE, value: $formInstanceID);

    NavigationUtilities::Redirect(target: "/form/$formInstanceID");
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
