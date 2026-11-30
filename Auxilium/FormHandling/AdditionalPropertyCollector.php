<?php

namespace Auxilium\FormHandling;

use Auxilium\Auxilium\AuxiliumScript;
use Auxilium\Enumerators\AdditionalPropertySubject;
use Auxilium\TwigHandling\Extensions\FormLocalisationExtension;
use Auxilium\Utilities\LocalisationUtilities;

final class AdditionalPropertyCollector
{
    /**
     * component types that MUST never become properties
     */
    private const array SKIPPED_TYPES = ['PASSWORD_FIELD', 'LIKERT_GRID'];

    private FormLocalisationExtension $localiser;

    public function __construct(
        private readonly array $formSpec,
        private readonly PageNavigator $navigator = new PageNavigator(),
    )
    {
        $this->localiser = new FormLocalisationExtension(
            static fn(): string => LocalisationUtilities::DEFAULT_LOCALE,
            LocalisationUtilities::DEFAULT_LOCALE
        );
    }

    public function collect(AdditionalPropertySubject $subject, array $formData): array
    {
        $vars = ['formData' => $formData];
        $visible = $this->navigator->buildVisiblePagesList($this->formSpec['pages']['page'] ?? [], $vars);

        $properties = [];
        $seenNames = [];

        foreach($visible['visiblePages'] as $page)
        {
            foreach($this->listOf($page['components']['component'] ?? []) as $component)
            {
                $mapping = $component['additionalProperty'] ?? null;
                if(!is_array($mapping) || ($mapping['subject'] ?? null) !== $subject->value)
                {
                    continue;
                }

                if(in_array($component['type'] ?? '', self::SKIPPED_TYPES, true))
                {
                    continue;
                }

                $displayName = trim((string)($mapping['name'] ?? ''));
                $canonicalName = trim((string)($mapping['canonicalName'] ?? ''));
                if($displayName === '' && $canonicalName === '')
                {
                    continue;
                }

                if(isset($component['renderIf']) && !AuxiliumScript::evaluate_expression($component['renderIf'], $vars))
                {
                    continue;
                }

                $key = $canonicalName !== '' ? $canonicalName : mb_strtolower($displayName);
                if(isset($seenNames[$key]))
                {
                    continue;
                }

                $content = $this->contentFor($component, $formData);
                if($content === '')
                {
                    continue;
                }

                $seenNames[$key] = true;
                $properties[] = [
                    'displayName'   => $displayName !== '' ? $displayName : $canonicalName,
                    'canonicalName' => $canonicalName !== '' ? $canonicalName : null,
                    'content'       => $content,
                    'contentType'   => 'text/plain',
                ];
            }
        }

        return $properties;
    }

    private function contentFor(array $component, array $formData): string
    {
        $fieldId = $component['id'];
        $options = $this->listOf($component['options']['option'] ?? []);

        switch($component['type'] ?? '')
        {
            case 'CHOICE_FIELD':
            case 'SELECT_FIELD':
            case 'DROPDOWN_FIELD':
                $value = (string)($formData[$fieldId] ?? '');
                if($value === '')
                {
                    return '';
                }
                $option = array_find($options, fn($option) => (string)($option['value'] ?? '') === $value);
                return $option !== null
                    ? $this->describeOption($option, $fieldId . '-' . $value, $formData)
                    : $value;

            case 'CHECKBOX_FIELD':
                $lines = [];
                foreach($options as $option)
                {
                    $optionValue = (string)($option['value'] ?? '');
                    $optionKey = $fieldId . '-' . $optionValue;
                    if($optionValue !== '' && ($formData[$optionKey] ?? null) === $optionValue)
                    {
                        $lines[] = $this->describeOption($option, $optionKey, $formData);
                    }
                }

                // legacy <haveOtherOption>
                if(($component['haveOtherOption'] ?? 'false') === 'true' && !empty($formData[$fieldId . '-other']))
                {
                    $text = trim((string)($formData[$fieldId . '-other-text'] ?? ''));
                    $lines[] = $text !== '' ? 'Other: ' . $text : 'Other';
                }

                return implode("\n", $lines);

            default:
                $value = $formData[$fieldId] ?? '';
                return is_scalar($value) ? trim((string)$value) : '';
        }
    }

    private function describeOption(array $option, string $optionKey, array $formData): string
    {
        $label = $this->localiser->localise($option['primaryLabel'] ?? null, LocalisationUtilities::DEFAULT_LOCALE);
        if($label === '')
        {
            $label = (string)($option['value'] ?? '');
        }

        if(($option['hasTextBox'] ?? 'false') === 'true')
        {
            $text = trim((string)($formData[$optionKey . '-text'] ?? ''));
            if($text !== '')
            {
                return $label . ': ' . $text;
            }
        }

        return $label;
    }

    private function listOf(mixed $value): array
    {
        if(!is_array($value) || $value === [])
        {
            return [];
        }
        return array_is_list($value) ? $value : [$value];
    }
}
