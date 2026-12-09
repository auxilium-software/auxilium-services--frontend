<?php

use Auxilium\ServiceInteractions\APIInteractions;
use Auxilium\Services\DataExport\Pdf\PdfExportService;
use Auxilium\TwigHandling\PageBuilder;
use Auxilium\Utilities\SecurityUtilities;
use Auxilium\Utilities\URIParsingUtilities;

require_once __DIR__ . '/../vendor/autoload.php';

try
{
    SecurityUtilities::RequireLogin();

    $caseId = URIParsingUtilities::GetUUIDFromURI(index: 0);

    $response = APIInteractions::Get(endpoint: '/api/v3/cases/' . rawurlencode($caseId));

    if($response->StatusCode === 404 || $response->StatusCode === 403)
    {
        PageBuilder::Render404();
    }
    if($response->StatusCode !== 200 || !is_array($response->Payload))
    {
        throw new RuntimeException("Could not retrieve case {$caseId} for PDF export (HTTP {$response->StatusCode}).");
    }

    $caseDetails = $response->Payload;

    $isCaseWorkerView = SecurityUtilities::IsAdmin()
        || in_array(needle: SecurityUtilities::GetUserId(), haystack: $caseDetails['workers'] ?? [], strict: true);

    $pdf = PdfExportService::BuildCaseSummary(
        caseDetails: $caseDetails,
        includeInternalDetail: $isCaseWorkerView,
    );
    $pdf->Output("I", $pdf->suggestedFileName(), true);
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
