<?php

namespace Auxilium\Services\DataExport\Pdf\Builders;

use Auxilium\Services\DataExport\Pdf\PdfBuilder;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

class CasePdfBuilder extends PdfBuilder
{
    private const int LINE_HEIGHT = 6;
    private const int LABEL_WIDTH = 55;

    private const float MARGIN_LEFT = 15;
    private const float MARGIN_TOP = 15;
    private const float MARGIN_RIGHT = 15;
    private const float MARGIN_BOTTOM = 22;

    private const int TITLE_SIZE = 24;
    private const int HEADING_SIZE = 17;
    private const int SUBHEADING_SIZE = 13;
    private const int BODY_SIZE = 11;
    private const int META_SIZE = 9;

    private const string ENUM_CONTENT_TYPE = "application/x-auxilium-data-enumumerator-value-id";
    private const string REDACTED_VALUE = "[REDACTED]";
    private const array SYSTEM_TIMELINE_ENTRY_TYPES = ["note.system", "note_system"];

    private array $CaseDetails;
    private array $Clients;
    private array $UserNames;
    private array $CasePropertySections;
    private array $ClientPropertySections;
    private array $Files;
    private bool $IncludeInternalDetail;
    private DateTimeImmutable $GeneratedAt;
    private DateTimeZone $DisplayTimeZone;

    public function __construct(
        array $caseDetails,
        array $clients,
        array $userNames,
        array $casePropertySections,
        array $clientPropertySections,
        array $files,
        bool $includeInternalDetail,
        DateTimeImmutable $generatedAt,
    )
    {
        parent::__construct(
            orientation: "P",
            unit: "mm",
            size: "A4",
        );

        $this->CaseDetails = $caseDetails;
        $this->Clients = $clients;
        $this->UserNames = $userNames;
        $this->CasePropertySections = $casePropertySections;
        $this->ClientPropertySections = $clientPropertySections;
        $this->Files = $files;
        $this->IncludeInternalDetail = $includeInternalDetail;
        $this->GeneratedAt = $generatedAt;
        $this->DisplayTimeZone = new DateTimeZone(date_default_timezone_get());

        $this->SetMargins(self::MARGIN_LEFT, self::MARGIN_TOP, self::MARGIN_RIGHT);
        $this->SetAutoPageBreak(true, self::MARGIN_BOTTOM);

        $this->SetTitle($this->_caseTitle(), true);
        $this->SetSubject("Case summary", true);
    }


    public function build(): void
    {
        $this->AddPage();

        $this->_titleBlock();

        $this->_heading($this->translate("Case Details"));
        $this->_caseDetails();

        $this->_heading($this->translate("Case Description"));
        $this->_text($this->_isBlank($this->CaseDetails["description"] ?? null)
                         ? $this->translate("None")
                         : $this->CaseDetails["description"]);

        $this->_heading($this->translate("Clients"));
        $this->_clients();

        $this->_heading($this->translate("Case Workers"));
        $this->_caseWorkers();

        $this->_heading($this->translate("Additional Properties"));
        if(!$this->_propertySections($this->CasePropertySections))
        {
            $this->_text($this->translate("None"));
        }

        if($this->IncludeInternalDetail)
        {
            $this->_heading($this->translate("ToDo List"));
            $this->_todos();

            $this->_heading($this->translate("Timeline"));
            $this->_timeline();
        }

        $this->_heading($this->translate("Files"));
        $this->_files();

        $this->currentY = (int)$this->GetY();
    }


    public function suggestedFileName(): string
    {
        $slug = mb_strtolower($this->_caseTitle(), "UTF-8")
                |> (static fn($x) => preg_replace("/[^\\p{L}\\p{N}]+/u", "-", $x))
                |> (static fn($x) => trim($x, "-"));
        $slug = rtrim(mb_substr($slug, 0, 60, "UTF-8"), "-");

        return "case-" . ($slug === "" ? "summary" : $slug) . "-" . $this->GeneratedAt->format("Y-m-d") . ".pdf";
    }


    private function _titleBlock(): void
    {
        $this->SetFont(self::GENERAL_FONT, "B", self::TITLE_SIZE);
        $this->MultiCell(0, 11, $this->_caseTitle(), 0, "L");

        $this->SetFont(self::GENERAL_FONT, "I", self::META_SIZE);
        $this->SetTextColor(90);
        $this->MultiCell(0, 5,
                         $this->translate("Case summary") . "  -  "
                         . $this->translate("Generated") . " "
                         . $this->GeneratedAt->setTimezone($this->DisplayTimeZone)->format("d/m/Y H:i")
            ,            0, "L");
        $this->SetTextColor(0);
        $this->Ln(2);
    }


    private function _caseDetails(): void
    {
        if(!$this->_isBlank($this->CaseDetails["customReference"] ?? null))
        {
            $this->_field($this->translate("Custom Reference"), $this->CaseDetails["customReference"]);
        }
        $this->_field($this->translate("Status"), $this->_translatedEnum($this->CaseDetails["status"] ?? null));
        if($this->IncludeInternalDetail)
        {
            $this->_field($this->translate("Sensitivity"), $this->_translatedEnum($this->CaseDetails["sensitivity"] ?? null));
        }
        $this->_field($this->translate("Created At"), $this->_formatDateTime($this->CaseDetails["createdAt"] ?? null));
        $this->_field($this->translate("Created By"), $this->_isBlank($this->CaseDetails["createdBy"] ?? null)
            ? $this->translate("System")
            : $this->_userName($this->CaseDetails["createdBy"]));
        $this->_field($this->translate("Last Updated At"), $this->_formatDateTime($this->CaseDetails["lastUpdatedAt"] ?? null)
            ?? $this->translate("Never"));
        $this->_field($this->translate("Case ID"), $this->CaseDetails["id"] ?? null);
    }


    private function _clients(): void
    {
        if(count($this->Clients) === 0)
        {
            $this->_text($this->translate("Client list empty"));
            return;
        }

        $isFirst = true;
        foreach($this->Clients as $client)
        {
            if(!$isFirst)
            {
                $this->Ln(self::LINE_HEIGHT / 2);
            }
            $isFirst = false;

            if($client["unavailable"] ?? false)
            {
                $this->_subheading($this->translate("Unknown user"));
                $this->_field($this->translate("User ID"), $client["id"] ?? null);
                continue;
            }

            $this->_subheading($this->_isBlank($client["fullName"] ?? null)
                                   ? $this->translate("Unnamed client")
                                   : $client["fullName"]);

            $this->_field($this->translate("Email Address"), $client["emailAddress"] ?? null);
            $this->_field($this->translate("Telephone Number"), $client["telephoneNumber"] ?? null);
            $this->_field($this->translate("Date of Birth"), $this->_formatDate($client["dateOfBirth"] ?? null));
            $this->_field($this->translate("Address"), $this->_formatAddress($client));

            $this->_propertySections($this->ClientPropertySections[(string)($client["id"] ?? "")] ?? []);
        }
    }


    private function _caseWorkers(): void
    {
        $workerIds = $this->CaseDetails["workers"] ?? [];

        if(count($workerIds) === 0)
        {
            $this->_text($this->translate("Case Worker list empty"));
            return;
        }

        foreach($workerIds as $workerId)
        {
            $this->_bullet($this->_userName($workerId));
        }
    }


    private function _propertySections(array $sections): bool
    {
        $sections = array_values(array_filter(
                                     $sections,
                                     static fn(array $section) => count($section["Properties"] ?? []) > 0
                                 ));

        if(count($sections) === 0)
        {
            return false;
        }

        $anyGroups = count(array_filter($sections, static fn(array $s) => $s["Group"] !== null)) > 0;

        foreach($sections as $section)
        {
            if($anyGroups)
            {
                $group = $section["Group"];
                $this->_groupHeading($group === null
                                         ? $this->translate("Other")
                                         : ($group["displayName"] ?? $group["canonicalName"] ?? ""));
            }

            foreach($section["Properties"] as $property)
            {
                $value = ($property["contentType"] ?? null) === self::ENUM_CONTENT_TYPE
                    ? ($property["displayValue"] ?? $property["content"] ?? null)
                    : ($property["content"] ?? null);

                $this->_field($property["displayName"] ?? "", $value);
            }
        }

        return true;
    }


    private function _todos(): void
    {
        $todos = $this->CaseDetails["todos"] ?? [];

        if(count($todos) === 0)
        {
            $this->_text($this->translate("No ToDo entries"));
            return;
        }

        $isFirst = true;
        foreach($todos as $todo)
        {
            if(!$isFirst)
            {
                $this->Ln(self::LINE_HEIGHT / 2);
            }
            $isFirst = false;

            $summary = $todo["summary"] ?? "";
            if(!$this->_isBlank($todo["priority"] ?? null))
            {
                $summary .= " (" . $this->_translatedEnum($todo["priority"]) . ")";
            }

            $this->_entryHeading($summary);
            $this->_field($this->translate("Status"), $this->_translatedEnum($todo["status"] ?? null));

            if(!$this->_isBlank($todo["due_date"] ?? null))
            {
                $this->_field($this->translate("Due"), $this->_formatDateTime($todo["due_date"]));
            }
            if(!$this->_isBlank($todo["completed_at"] ?? null))
            {
                $this->_field($this->translate("Completed"), $this->_formatDateTime($todo["completed_at"]));
            }
            if(!$this->_isBlank($todo["assigned_to"] ?? null))
            {
                $this->_field($this->translate("Assigned To"), $this->_userName($todo["assigned_to"]));
            }
            if(!$this->_isBlank($todo["description"] ?? null))
            {
                $this->_text($todo["description"]);
            }
        }
    }


    private function _timeline(): void
    {
        $entries = $this->CaseDetails["timeline"] ?? [];

        if(count($entries) === 0)
        {
            $this->_text($this->translate("No Timeline entries"));
            return;
        }

        $isFirst = true;
        foreach($entries as $entry)
        {
            if(!$isFirst)
            {
                $this->Ln(self::LINE_HEIGHT / 2);
            }
            $isFirst = false;

            $isSystemEntry = in_array(
                strtolower((string)($entry["entryType"] ?? "")),
                self::SYSTEM_TIMELINE_ENTRY_TYPES,
                true
            );

            $title = $this->translate((string)($entry["title"] ?? ""));
            if(!$this->_isBlank($entry["affectedUserId"] ?? null))
            {
                $title .= ": " . $this->_userName($entry["affectedUserId"]);
            }

            $meta = $this->_formatDateTime($entry["occurredAtUtc"] ?? null) ?? "";
            if(!$this->_isBlank($entry["actorUserId"] ?? null))
            {
                $meta .= "  -  " . $this->_userName($entry["actorUserId"]);
            }

            $this->_keepWithNext(self::LINE_HEIGHT * 3);
            $this->SetFont(self::GENERAL_FONT, "I", self::META_SIZE);
            $this->SetTextColor(90);
            $this->Cell(0, 5, $meta, 0, 1, "L");
            $this->SetTextColor(0);

            $this->SetFont(self::GENERAL_FONT, $isSystemEntry ? "I" : "B", self::BODY_SIZE);
            $this->MultiCell(0, self::LINE_HEIGHT, $title, 0, "L");

            if(!$this->_isBlank($entry["description"] ?? null))
            {
                $this->_text($entry["description"]);
            }
        }
    }


    private function _files(): void
    {
        if(count($this->Files) === 0)
        {
            $this->_text($this->translate("File list empty"));
            return;
        }

        foreach($this->Files as $file)
        {
            $details = array_filter([
                                        $this->_formatFileSize($file["size"] ?? null),
                                        $this->_formatDateTime($file["createdAt"] ?? null),
                                    ]);

            $line = ($file["filename"] ?? $this->translate("Unknown file"))
                . (count($details) > 0 ? "  (" . implode(", ", $details) . ")" : "");

            $this->_bullet($line);
        }
    }


    public function Footer(): void
    {
        $this->SetY(-15);
        $this->SetFont(self::GENERAL_FONT, "I", 8);
        $this->SetTextColor(90);
        $this->Cell(0, 10,
                    $this->translate("Page {page} of {total}", ["{page}" => (string)$this->PageNo(), "{total}" => "{nb}"])
            ,       0, 0, "C");
        $this->SetTextColor(0);
    }


    private function _caseTitle(): string
    {
        $title = (string)($this->CaseDetails["title"] ?? "");
        return $title === "" ? $this->translate("Untitled case") : $title;
    }


    private function _userName(mixed $userId): string
    {
        $userId = (string)$userId;
        $name = $this->UserNames[$userId] ?? null;

        return $this->_isBlank($name) ? $this->translate("Unknown user") . " ({$userId})" : $name;
    }


    private function _translatedEnum(mixed $value): ?string
    {
        return $this->_isBlank($value) ? null : $this->translate((string)$value);
    }


    private function _formatAddress(array $user): ?string
    {
        $parts = [];
        foreach(["addressLine1", "addressLine2", "town", "county", "postcode", "country"] as $key)
        {
            $part = trim((string)($user[$key] ?? ""));
            if($part !== "")
            {
                $parts[] = $part;
            }
        }

        $parts = array_values(array_unique($parts));

        return count($parts) === 0 ? null : implode("\n", $parts);
    }


    private function _formatDate(?string $value): ?string
    {
        if($this->_isBlank($value) || $value === self::REDACTED_VALUE)
        {
            return $value === self::REDACTED_VALUE ? $value : null;
        }

        try
        {
            return (new DateTimeImmutable($value))->format("d/m/Y");
        }
        catch(Exception)
        {
            return $value;
        }
    }


    private function _formatDateTime(?string $value): ?string
    {
        if($this->_isBlank($value))
        {
            return null;
        }

        try
        {
            return new DateTimeImmutable($value, new DateTimeZone("UTC"))
                ->setTimezone($this->DisplayTimeZone)
                ->format("d/m/Y H:i");
        }
        catch(Exception)
        {
            return $value;
        }
    }


    private function _formatFileSize(mixed $bytes): ?string
    {
        if(!is_numeric($bytes))
        {
            return null;
        }

        $bytes = (float)$bytes;
        $units = ["B", "KB", "MB", "GB"];
        $unit = 0;
        while($bytes >= 1024 && $unit < count($units) - 1)
        {
            $bytes /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string)(int)$bytes : number_format($bytes, 1)) . " " . $units[$unit];
    }


    private function _isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === "");
    }


    private function _stringify(mixed $value): string
    {
        return match(true)
        {
            $this->_isBlank($value)         => $this->translate("Not recorded"),
            is_bool($value)                 => $this->translate($value ? "Yes" : "No"),
            is_array($value)                => count($value) === 0
                ? $this->translate("Not recorded")
                : implode(", ", array_map(fn($v) => $this->_stringify($v), $value)),
            default                         => (string)$value,
        };
    }


    private function _heading(string $text): void
    {
        $this->Ln(5);
        $this->_keepWithNext(9 + self::LINE_HEIGHT * 2);
        $this->SetFont(self::GENERAL_FONT, "B", self::HEADING_SIZE);
        $this->Cell(0, 9, $text, 0, 1, "L");

        $y = $this->GetY();
        $this->SetDrawColor(160);
        $this->Line($this->lMargin, $y, $this->w - $this->rMargin, $y);
        $this->SetDrawColor(0);
        $this->Ln(2);
    }


    private function _subheading(string $text): void
    {
        $this->_keepWithNext(8 + self::LINE_HEIGHT * 2);
        $this->SetFont(self::GENERAL_FONT, "B", self::SUBHEADING_SIZE);
        $this->MultiCell(0, 8, $text, 0, "L");
    }


    private function _entryHeading(string $text): void
    {
        $this->_keepWithNext(self::LINE_HEIGHT * 3);
        $this->SetFont(self::GENERAL_FONT, "B", self::BODY_SIZE);
        $this->MultiCell(0, self::LINE_HEIGHT, $text, 0, "L");
    }


    private function _groupHeading(string $text): void
    {
        $this->Ln(2);
        $this->_keepWithNext(self::LINE_HEIGHT * 3);
        $this->SetFont(self::GENERAL_FONT, "B", self::BODY_SIZE);
        $this->SetTextColor(70);
        $this->Cell(0, self::LINE_HEIGHT, $text, "B", 1, "L");
        $this->SetTextColor(0);
        $this->Ln(1);
    }


    private function _field(string $label, mixed $value): void
    {
        $this->_keepWithNext(self::LINE_HEIGHT);

        $this->SetFont(self::GENERAL_FONT, "B", self::BODY_SIZE);
        $labelText = $label === "" ? "" : $label . ":";

        if($this->GetStringWidth($labelText) > self::LABEL_WIDTH - 2)
        {
            $this->MultiCell(0, self::LINE_HEIGHT, $labelText, 0, "L");
            $this->SetX($this->lMargin + self::LABEL_WIDTH);
        }
        else
        {
            $this->Cell(self::LABEL_WIDTH, self::LINE_HEIGHT, $labelText, 0, 0, "L");
        }

        $this->SetFont(self::GENERAL_FONT, "R", self::BODY_SIZE);
        $this->MultiCell(0, self::LINE_HEIGHT, $this->_stringify($value), 0, "L");
    }


    private function _text(string $text): void
    {
        $this->SetFont(self::GENERAL_FONT, "R", self::BODY_SIZE);
        $this->MultiCell(0, self::LINE_HEIGHT, $text, 0, "L");
    }


    private function _bullet(string $text): void
    {
        $this->_keepWithNext(self::LINE_HEIGHT);
        $this->SetFont(self::GENERAL_FONT, "R", self::BODY_SIZE);
        $this->Cell(5, self::LINE_HEIGHT, "•", 0, 0, "L");
        $this->MultiCell(0, self::LINE_HEIGHT, $text, 0, "L");
    }


    private function _keepWithNext(float $height): void
    {
        if($this->GetY() + $height > $this->PageBreakTrigger)
        {
            $this->AddPage();
        }
    }
}

