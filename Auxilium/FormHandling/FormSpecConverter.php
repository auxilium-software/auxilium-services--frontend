<?php

namespace Auxilium\FormHandling;

use RuntimeException;
use SimpleXMLElement;

final class FormSpecConverter
{
    private const string XML_NS = 'http://www.w3.org/XML/1998/namespace';

    private const array LIST_ELEMENTS = [
        'page',
        'component',
        'option',
        'statement',
        'translation',
        'item',
        'apiRequest',
    ];

    public static function fromFile(string $path): array
    {
        $contents = @file_get_contents($path);

        if ($contents === false)
        {
            throw new RuntimeException(sprintf('Form spec not found at "%s"', $path));
        }

        return self::fromString($contents, $path);
    }

    public static function fromString(string $xml, string $sourceName = 'form spec'): array
    {
        $previous = libxml_use_internal_errors(true);

        try
        {
            $root = simplexml_load_string($xml);

            if ($root === false)
            {
                $message = libxml_get_last_error()?->message ?? 'unknown error';
                throw new RuntimeException(sprintf('Could not parse %s: %s', $sourceName, trim($message)));
            }
        }
        finally
        {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return self::toArray($root);
    }

    public static function toArray(SimpleXMLElement $root): array
    {
        $converted = self::convert($root);

        return is_array($converted) ? $converted : ['#text' => $converted];
    }

    private static function convert(SimpleXMLElement $element): array|string
    {
        if ($element->getName() === 'translation')
        {
            $out  = ['#text' => trim(dom_import_simplexml($element)->textContent)];
            $lang = trim((string) $element->attributes(self::XML_NS)?->lang);

            if ($lang !== '')
            {
                $out['@xml:lang'] = $lang;
            }

            return $out;
        }

        $attributes = [];
        foreach ($element->attributes() as $name => $value)
        {
            $attributes[$name] = (string) $value;
        }

        $children = $element->children();

        if ($children->count() === 0)
        {
            $text = trim((string) $element);

            if ($text !== '')
            {
                return $text;
            }

            return $attributes === [] ? [] : ['@attributes' => $attributes];
        }

        $out = [];

        if ($attributes !== [])
        {
            $out['@attributes'] = $attributes;
        }

        $grouped = [];
        foreach ($children as $name => $child)
        {
            $grouped[$name][] = self::convert($child);
        }

        foreach ($grouped as $name => $values)
        {
            $out[$name] = (count($values) > 1 || in_array($name, self::LIST_ELEMENTS, true))
                ? $values
                : $values[0];
        }

        return $out;
    }
}
