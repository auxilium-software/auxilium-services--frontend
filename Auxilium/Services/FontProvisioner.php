<?php

declare(strict_types=1);

namespace Auxilium\Services;

use RuntimeException;

final class FontProvisioner
{
    public const string FONT_DIRECTORY = __DIR__ . "/../../Public/Static/Fonts";
    public const string CACHE_DIRECTORY = __DIR__ . "/../../LocalStorage/Cache/Fonts";

    public static function resolve(string $baseName): string
    {
        $fileName = "{$baseName}.ttf";
        $ttfPath = self::FONT_DIRECTORY . "/{$fileName}";

        if(!is_file($ttfPath))
        {
            throw new RuntimeException("Font source not found: {$ttfPath}");
        }

        return $fileName;
    }

    public static function prepareCache(): string
    {
        $unifontDirectory = self::CACHE_DIRECTORY . "/unifont";

        if(!is_dir($unifontDirectory))
        {
            if(!mkdir($unifontDirectory, 0775, true) && !is_dir($unifontDirectory))
            {
                throw new RuntimeException(sprintf('Directory "%s" was not created', $unifontDirectory));
            }
        }

        return self::CACHE_DIRECTORY . "/";
    }
}
