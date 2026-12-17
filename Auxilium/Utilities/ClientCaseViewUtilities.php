<?php

namespace Auxilium\Utilities;

use Auxilium\Enumerators\CaseCapability;

final class ClientCaseViewUtilities
{
    public static function GetClientCapabilities(): array
    {
        $configuration = ConfigurationUtilities::GetClientCaseViewConfiguration();

        return array_map(
            static fn(string $name) => CaseCapability::from($name),
            $configuration['Capabilities'] ?? []
        );
    }

    public static function Has(array $capabilities, CaseCapability $capability): bool
    {
        return in_array(needle: $capability, haystack: $capabilities, strict: true);
    }

    public static function RedactCase(array $caseData, array $capabilities): array
    {
        if (!self::Has($capabilities, CaseCapability::VIEW_INTERNAL_DETAIL))
        {
            $caseData['lastUpdatedBy'] = null;
            $caseData['customReference'] = null;
            $caseData['sensitivity'] = null;
            $caseData['clientSummaries'] = [];
            $caseData['todos'] = [];
            $caseData['timeline'] = [];
        }

        if (!self::Has($capabilities, CaseCapability::VIEW_PROPERTIES))
        {
            $caseData['additionalProperties'] = [];
        }

        if (!self::Has($capabilities, CaseCapability::VIEW_FILES))
        {
            $caseData['files'] = [];
        }

        if (!self::Has($capabilities, CaseCapability::VIEW_MESSAGES))
        {
            $caseData['messages'] = [];
        }

        $caseData['referrer'] = null;

        return $caseData;
    }
}
