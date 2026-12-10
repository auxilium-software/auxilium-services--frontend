<?php

namespace Auxilium\FormHandling;

use Auxilium\Utilities\JWTUtilities;
use Auxilium\Utilities\LocalisationUtilities;

final class ExpressionVariables
{
    public static function build(array $formSpec, array $formInstance): array
    {
        $isAuthenticated = ($formSpec['requireAuthentication'] ?? 'false') === 'true' && JWTUtilities::IsLoggedIn();

        return [
            'formData'      => $formInstance['Data'] ?? [],
            'parameters'    => $formInstance['Parameters'] ?? [],
            'responses'     => array_column($formInstance['CompletedRequests'] ?? [], 'Response', 'ID'),
            'currentUser'   => [
                'id' => $isAuthenticated ? JWTUtilities::GetJwtInfo()->Sub : ($formInstance['UserID'] ?? null),
            ],
            'currentLocale' => LocalisationUtilities::GetActiveLocale(),
        ];
    }
}
