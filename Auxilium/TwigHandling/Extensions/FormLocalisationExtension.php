<?php

namespace Auxilium\TwigHandling\Extensions;

use SimpleXMLElement;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class FormLocalisationExtension extends AbstractExtension
{
    private const string XML_NS = 'http://www.w3.org/XML/1998/namespace';

    /**
     * @var callable():string
     */
    private $localeResolver;

    private string $defaultLocale;

    public function __construct(callable $localeResolver, string $defaultLocale = 'en-GB')
    {
        $this->localeResolver = $localeResolver;
        $this->defaultLocale  = $defaultLocale;
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('localise', [$this, 'localise']),
        ];
    }

    public function localise(mixed $node, ?string $locale = null): string
    {
        if($node === null)
        {
            return '';
        }

        // plain text: an un-migrated field, or already-resolved text (including user-entered answers on the review page).
        // pass through untouched - user line breaks matter.
        if(is_scalar($node))
        {
            return (string)$node;
        }

        $translations = $this->extractTranslations($node);

        // no <translation> children: treat the node's own text as the value (or nothing, for an empty element)
        if($translations === [])
        {
            return $node instanceof SimpleXMLElement ? self::tidyWhitespace((string)$node) : '';
        }

        $locale = $locale ?? ($this->localeResolver)();

        return $this->pick($translations, (string)$locale);
    }

    private function extractTranslations(mixed $node): array
    {
        $out = [];

        if($node instanceof SimpleXMLElement)
        {
            foreach($node->translation as $translation)
            {
                $attrs = $translation->attributes(self::XML_NS);
                $this->addTranslation($out, (string)$attrs?->lang, (string)$translation);
            }
            return $out;
        }

        if(!is_array($node) || !isset($node['translation']))
        {
            return $out;
        }

        $items = $node['translation'];

        // a lone translation that hasn't been wrapped in a list
        if(is_array($items) && !array_is_list($items))
        {
            $items = [$items];
        }

        foreach((array)$items as $item)
        {
            if(is_array($item))
            {
                $this->addTranslation($out, (string)($item['lang'] ?? ''), (string)($item['#text'] ?? ''));
            }
            elseif(is_scalar($item))
            {
                // no language information at all - assume the source language
                $this->addTranslation($out, '', (string)$item);
            }
        }

        return $out;
    }

    private function addTranslation(array &$out, string $lang, string $text): void
    {
        $text = self::tidyWhitespace($text);
        if($text === '')
        {
            // an untranslated placeholder - skip it so the fallback chain kicks in
            return;
        }

        $lang = trim($lang) === '' ? $this->defaultLocale : $lang;
        $key = $this->normalise($lang);

        // first one wins if a language is (wrongly) given twice
        $out[$key] ??= $text;
    }

    private function pick(array $translations, string $locale): string
    {
        foreach($this->candidates($locale) as $candidate)
        {
            if(isset($translations[$candidate]))
            {
                return $translations[$candidate];
            }
        }

        // configured default, then whatever is first as a last resort, just so text is never blank just because the active locale is missing
        $default = $this->normalise($this->defaultLocale);
        return $translations[$default] ?? (string)reset($translations);
    }

    private function candidates(string $locale): array
    {
        $locale = $this->normalise($locale);
        if($locale === '')
        {
            return [];
        }

        $candidates = [$locale];
        if(str_contains($locale, '-'))
        {
            $candidates[] = explode('-', $locale)[0];
        }

        return $candidates;
    }

    private function normalise(string $languageTag): string
    {
        return $languageTag
                |> trim(...)
                |> (static fn($x) => str_replace('_', '-', $x))
                |> strtolower(...);
    }

    private static function tidyWhitespace(string $text): string
    {
        $paragraphs = preg_split('/\R[ \t]*\R\s*/u', trim($text)) ?: [];

        $paragraphs = array_map(
            static fn(string $p): string => trim(preg_replace('/\s+/u', ' ', $p) ?? $p),
            $paragraphs
        );

        return implode("\n\n", array_filter($paragraphs, static fn(string $p): bool => $p !== ''));
    }
}
