<?php

namespace Auxilium\Services\DataExport\Pdf;

use Auxilium\Services\FontProvisioner;
use Auxilium\Utilities\LocalisationUtilities;
use RuntimeException;
use tFPDF;

class PdfBuilder extends tFPDF
{
    const string GENERAL_FONT = "Atkinson Hyperlegible Next";

    protected int $currentY = 10;

    public function __construct(
        string $orientation = "P",
        string $unit = "mm",
        string $size = "A4"
    )
    {
        $fontDirectory = FontProvisioner::FONT_DIRECTORY . "/";
        if(!defined("_SYSTEM_TTFONTS"))
        {
            define("_SYSTEM_TTFONTS", $fontDirectory);
        }
        elseif(realpath(_SYSTEM_TTFONTS) !== realpath($fontDirectory))
        {
            throw new RuntimeException("_SYSTEM_TTFONTS is already defined as " . _SYSTEM_TTFONTS . ".");
        }

        parent::__construct($orientation, $unit, $size);

        $this->fontpath = FontProvisioner::prepareCache();

        $this->AliasNbPages();

        $this->AddFont(self::GENERAL_FONT, "R", FontProvisioner::resolve("AtkinsonHyperlegibleNext-Regular"), true);
        $this->AddFont(self::GENERAL_FONT, "B", FontProvisioner::resolve("AtkinsonHyperlegibleNext-Bold"), true);
        $this->AddFont(self::GENERAL_FONT, "I", FontProvisioner::resolve("AtkinsonHyperlegibleNext-Italic"), true);
        $this->AddFont(self::GENERAL_FONT, "BI", FontProvisioner::resolve("AtkinsonHyperlegibleNext-BoldItalic"), true);

        $this->SetCreator("Auxilium", true);
    }


    protected function increaseY(int $by): void
    {
        $this->currentY += $by;
        $this->SetY($this->currentY);
    }


    protected function translate(string $text, array $substitutions = []): string
    {
        return LocalisationUtilities::Translate($text, $substitutions);
    }
}
