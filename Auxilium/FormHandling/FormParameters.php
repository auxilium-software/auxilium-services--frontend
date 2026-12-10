<?php

namespace Auxilium\FormHandling;

use Auxilium\Enumerators\FormParameterType;
use InvalidArgumentException;

final class FormParameters
{
    public static function validate(array $formSpec, array $parameters): array
    {
        $formSpecID = $formSpec['id'] ?? 'unknown';
        $validated = [];

        foreach(self::getDeclarations($formSpec) as $declaration)
        {
            $id = $declaration['id'];
            $type = FormParameterType::tryFrom($declaration['type'] ?? '');
            if($type === null)
            {
                throw new InvalidArgumentException("Parameter '$id' on form '$formSpecID' has an unknown type.");
            }

            $value = $parameters[$id] ?? null;
            unset($parameters[$id]);

            if($value === null || $value === '')
            {
                if(($declaration['required'] ?? 'false') === 'true')
                {
                    throw new InvalidArgumentException("Form '$formSpecID' needs the parameter '$id'.");
                }

                $validated[$id] = null;
                continue;
            }

            if(!$type->Accepts($value))
            {
                throw new InvalidArgumentException(
                    "Parameter '$id' on form '$formSpecID' isn't a valid $type->value."
                );
            }

            $validated[$id] = $value;
        }

        if($parameters !== [])
        {
            throw new InvalidArgumentException(
                "Form '$formSpecID' doesn't declare the parameter(s): " . implode(', ', array_keys($parameters))
            );
        }

        return $validated;
    }

    private static function getDeclarations(array $formSpec): array
    {
        $parameters = $formSpec['parameters'] ?? [];

        // an empty <parameters> block is converted to an empty string
        return is_array($parameters) ? ($parameters['parameter'] ?? []) : [];
    }
}
