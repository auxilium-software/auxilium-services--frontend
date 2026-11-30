<?php

namespace Auxilium\FormHandling;

use Auxilium\Auxilium\AuxiliumScript;

/**
 * Builds and processes review page components
 */
final class ReviewPageBuilder
{
    private const FIELD_REFERENCE_PATTERN = '/^\$formData\[(["\'])([^"\']+)\1\]$/';

    private array $componentIndex = [];

    /**
     * Retrieves and processes components for the review page
     *
     * @param array $formSpec The form specification
     * @param array $vars Variables for expression evaluation
     * @return array Array of visible components with processed values
     */
    public function getVisibleComponents(array $formSpec, array $vars): array
    {
        $this->buildComponentIndex($formSpec);

        if(($formSpec['reviewPage']['autoGenerate'] ?? 'false') === 'true')
        {
            $components = $this->generateComponents($formSpec, $vars);
        }
        elseif(isset($formSpec['reviewPage']['components']['component']))
        {
            $components = $this->normalizeToList($formSpec['reviewPage']['components']['component']);
        }
        else
        {
            return [];
        }
        $visibleComponents = [];

        foreach($components as $component)
        {
            $condition = $component['if'] ?? 'true';

            if(!AuxiliumScript::evaluate_expression($condition, $vars))
            {
                continue;
            }

            $processedComponent = $component;

            if(isset($component['value']) && is_string($component['value']) && str_contains($component['value'], '$'))
            {
                $processedComponent['value'] = AuxiliumScript::evaluate_expression($component['value'], $vars);
            }

            // handle DESCRIPTION_LISTs
            if(($component['type'] ?? '') === 'DESCRIPTION_LIST' && isset($component['dictionary']['item']))
            {
                $processedComponent['dictionary']['item'] = $this->processDescriptionListItems(
                    $component['dictionary']['item'],
                    $vars
                );
            }

            $visibleComponents[] = $processedComponent;
        }

        return $visibleComponents;
    }

    private function generateComponents(array $formSpec, array $vars): array
    {
        $visible = (new PageNavigator())->buildVisiblePagesList($formSpec['pages']['page'] ?? [], $vars);
        $formData = $vars['formData'] ?? [];
        $generated = [];

        foreach($visible['visiblePages'] as $page)
        {
            if(($page['abandonForm'] ?? 'false') === 'true')
            {
                continue;
            }

            $items = [];
            foreach($this->normalizeToList($page['components']['component'] ?? []) as $component)
            {
                if(($component['type'] ?? '') === 'PASSWORD_FIELD' || ($component['hideOnReviewPage'] ?? 'false') === 'true')
                {
                    continue;
                }

                $label = !empty($component['primaryLabel']) ? $component['primaryLabel'] : ($page['title'] ?? $component['id']);

                if(($component['type'] ?? '') === 'LIKERT_GRID')
                {
                    // one line per statement, answered with the scale's label
                    foreach($this->normalizeToList($component['statements']['statement'] ?? []) as $statement)
                    {
                        $answer = (string)($formData[$component['id'] . '-' . ($statement['id'] ?? '')] ?? '');
                        $scaleLabel = '';
                        foreach($this->normalizeToList($component['scale']['option'] ?? []) as $scaleOption)
                        {
                            if($answer !== '' && (string)($scaleOption['value'] ?? '') === $answer)
                            {
                                $scaleLabel = $scaleOption['primaryLabel'] ?? $answer;
                            }
                        }
                        $items[] = ['key' => $statement['primaryLabel'] ?? $statement['id'], 'value' => $scaleLabel];
                    }
                    continue;
                }

                $items[] = ['key' => $label, 'value' => '$formData["' . $component['id'] . '"]'];
            }

            if($items === [])
            {
                continue;
            }

            $generated[] = [
                'type'       => 'SUBHEADING',
                'value'      => $page['title'] ?? $page['id'],
                'jumpToPage' => $page['id'],
                'if'         => 'true',
            ];
            $generated[] = [
                'type'       => 'DESCRIPTION_LIST',
                'if'         => 'true',
                'dictionary' => ['item' => $items],
            ];
        }

        return $generated;
    }

    private function buildComponentIndex(array $formSpec): void
    {
        $this->componentIndex = [];

        foreach($formSpec['pages']['page'] ?? [] as $page)
        {
            foreach($this->normalizeToList($page['components']['component'] ?? []) as $component)
            {
                $id = $component['id'] ?? null;
                if(is_string($id) && !isset($this->componentIndex[$id]))
                {
                    $this->componentIndex[$id] = $component;
                }
            }
        }
    }

    private function normalizeToList(mixed $value): array
    {
        if(!is_array($value) || $value === [])
        {
            return [];
        }

        if(array_is_list($value))
        {
            return $value;
        }

        return [$value];
    }

    /**
     * Processes items for a description list component
     *
     * @param mixed $items The items to process
     * @param array $vars Variables for expression evaluation
     * @return array Processed items
     */
    private function processDescriptionListItems(mixed $items, array $vars): array
    {
        if(!is_array($items))
        {
            return [];
        }

        // single key-value pair
        if(array_key_exists('key', $items) && array_key_exists('value', $items))
        {
            return [$this->processDescriptionListItem($items, $vars)];
        }

        if(!isset($items[0]))
        {
            return [];
        }

        // array of objects
        if(is_array($items[0]))
        {
            return array_values(array_filter(
                array_map(
                    fn($item) => is_array($item) && array_key_exists('key', $item) && array_key_exists('value', $item)
                        ? $this->processDescriptionListItem($item, $vars)
                        : null,
                    $items
                )
            ));
        }

        // flat array (alternating keys and values)
        if(is_string($items[0]))
        {
            return $this->processFlatArrayItems($items, $vars);
        }

        return [];
    }

    /**
     *
     * @param array $item The item with 'key' and 'value'
     * @param array $vars Variables for expression evaluation
     * @return array Processed item
     */
    private function processDescriptionListItem(array $item, array $vars): array
    {
        $key = $item['key'];
        $expression = is_string($item['value']) ? trim($item['value']) : '';
        $formData = $vars['formData'] ?? [];

        $fieldId = null;
        if(preg_match(self::FIELD_REFERENCE_PATTERN, $expression, $matches))
        {
            $fieldId = $matches[2];
        }
        elseif($expression !== '' && !str_contains($expression, '$') && isset($this->componentIndex[$expression]))
        {
            $fieldId = $expression;
        }

        $component = $fieldId !== null ? ($this->componentIndex[$fieldId] ?? null) : null;

        if(($component['type'] ?? null) === 'CHECKBOX_FIELD')
        {
            return [
                'key'    => $key,
                'values' => $this->collectCheckboxAnswers($component, $formData),
            ];
        }

        if($fieldId !== null && $component === null && $this->looksLikeCheckboxField($fieldId, $formData))
        {
            return [
                'key'    => $key,
                'values' => array_map(
                    fn($value) => ['label' => $value, 'detail' => null],
                    $this->collectCheckboxValues($fieldId, $formData)
                ),
            ];
        }

        $value = str_contains($expression, '$')
            ? AuxiliumScript::evaluate_expression($expression, $vars)
            : $item['value'];

        if(is_array($value) && !isset($value['translation']))
        {
            $value = array_values(array_filter($value, fn($v) => $v !== '' && $v !== null && $v !== 'TRUE' && $v !== true));
            return [
                'key'    => $key,
                'values' => array_map(fn($v) => ['label' => $v, 'detail' => null], $value),
            ];
        }

        $detail = null;
        if(is_string($value) && $component !== null)
        {
            $option = $this->findOption($component, $value);
            if($option !== null)
            {
                $detail = $this->optionDetail($option, $fieldId . '-' . $value, $formData);
                $value = !empty($option['primaryLabel']) ? $option['primaryLabel'] : $value;
            }
        }

        return ['key' => $key, 'value' => $value, 'detail' => $detail];
    }

    private function collectCheckboxAnswers(array $component, array $formData): array
    {
        $fieldId = $component['id'];
        $answers = [];

        foreach($this->normalizeToList($component['options']['option'] ?? []) as $option)
        {
            $optionValue = $option['value'] ?? '';
            $optionKey = $fieldId . '-' . $optionValue;

            if($optionValue === '' || ($formData[$optionKey] ?? null) !== $optionValue)
            {
                continue;
            }

            $answers[] = [
                'label'  => !empty($option['primaryLabel']) ? $option['primaryLabel'] : $optionValue,
                'detail' => $this->optionDetail($option, $optionKey, $formData),
            ];
        }

        if(($component['haveOtherOption'] ?? 'false') === 'true' && !empty($formData[$fieldId . '-other']))
        {
            $text = trim((string)($formData[$fieldId . '-other-text'] ?? ''));
            $answers[] = ['label' => 'Other', 'detail' => $text !== '' ? $text : null];
        }

        return $answers;
    }

    private function findOption(array $component, string $value): ?array
    {
        foreach($this->normalizeToList($component['options']['option'] ?? []) as $option)
        {
            if(($option['value'] ?? null) === $value)
            {
                return $option;
            }
        }

        return null;
    }

    private function optionDetail(array $option, string $optionKey, array $formData): ?string
    {
        if(($option['hasTextBox'] ?? 'false') !== 'true')
        {
            return null;
        }

        $text = trim((string)($formData[$optionKey . '-text'] ?? ''));
        return $text !== '' ? $text : null;
    }

    /**
     * Heuristic to detect if a field name refers to a checkbox field
     *
     * @param string $fieldName The field name to check
     * @param array $formData The form data
     * @return bool True if this looks like a checkbox field
     */
    private function looksLikeCheckboxField(string $fieldName, array $formData): bool
    {
        $prefix = $fieldName . '-';
        $matchCount = 0;

        foreach(array_keys($formData) as $key)
        {
            if(str_starts_with($key, $prefix))
            {
                $matchCount++;
                if($matchCount >= 2) // multiple matches == checkbox field
                {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Collects all selected checkbox values for a given field
     *
     * @param string $fieldName The base field name (e.g., "do_any_of_the_below_apply_to_you")
     * @param array $formData The form data to search
     * @return array Array of selected values
     */
    private function collectCheckboxValues(string $fieldName, array $formData): array
    {
        $selected = [];
        $prefix = $fieldName . '-';

        foreach($formData as $key => $value)
        {
            // check if this key belongs to our checkbox field
            if(empty($value) || !str_starts_with($key, $prefix))
            {
                continue;
            }

            if($key !== $prefix . 'other-text' && FormDataHelpers::isOptionTextKey($key, $formData))
            {
                continue;
            }

            if($key === $prefix . 'other')
            {
                $otherTextKey = $prefix . 'other-text';
                $selected[] = !empty($formData[$otherTextKey])
                    ? 'Other: ' . $formData[$otherTextKey]
                    : 'Other';
            }
            elseif($key !== $prefix . 'other-text' && $value !== 'TRUE' && $value !== true)
            {
                $selected[] = $value;
            }
        }

        return $selected;
    }

    /**
     * Processes flat array items (alternating keys and values)
     *
     * @param array $items Flat array of alternating keys and values
     * @param array $vars Variables for expression evaluation
     * @return array Processed items
     */
    private function processFlatArrayItems(array $items, array $vars): array
    {
        $processedItems = [];
        for($i = 0, $iMax = count($items); $i < $iMax; $i += 2)
        {
            if(isset($items[$i + 1]))
            {
                $processedItems[] = $this->processDescriptionListItem([
                    'key' => $items[$i],
                    'value' => $items[$i + 1]
                ], $vars);
            }
        }
        return $processedItems;
    }
}
