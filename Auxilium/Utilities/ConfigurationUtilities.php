<?php

namespace Auxilium\Utilities;

use Auxilium\Enumerators\EnvironmentVariable;
use Exception;
use SimpleXMLElement;
use Symfony\Component\Yaml\Yaml;

final class ConfigurationUtilities
{
    public static array $SystemConfiguration;
    public static array $UserConfiguration;


    public static function GetSystemConfiguration(): array
    {
        if(isset(self::$SystemConfiguration))
        {
            return self::$SystemConfiguration;
        }

        $filePath = __DIR__ . "/../../Configuration/System/System.yaml";

        if($filePath !== false)
        {
            $filePath = str_replace(search: '"', replace: '', subject: $filePath);
            if(file_exists($filePath))
            {
                $temp = file_get_contents($filePath);
                self::$SystemConfiguration = Yaml::parse($temp);
                return self::$SystemConfiguration;
            }
            throw new Exception("Configuration file not found at " . $filePath);
        }
        throw new Exception("Configuration file not specified");
    }
    public static function GetUserConfiguration(): array
    {
        if(isset(self::$UserConfiguration))
        {
            return self::$UserConfiguration;
        }

        $filePath = getenv(EnvironmentVariable::CONFIG_FILE_LOCATION->value);

        if($filePath !== false)
        {
            $filePath = str_replace(search: '"', replace: '', subject: $filePath);
            if(file_exists($filePath))
            {
                $temp = file_get_contents($filePath);
                self::$UserConfiguration = Yaml::parse($temp);
                return self::$UserConfiguration;
            }
            throw new Exception("Configuration file not found at " . $filePath);
        }
        throw new Exception("Configuration file not specified");
    }


    private const FORM_LIST_ELEMENTS = ['page', 'component', 'option', 'statement', 'item', 'apiRequest', 'translation', 'parameter'];

    private const XML_NAMESPACE = 'http://www.w3.org/XML/1998/namespace';

    public static function GetFormDefinition(string $target): array
    {
        $filePath = __DIR__ . "/../../Configuration/FormDefinitions/" . $target . ".aux3form";
        if(!file_exists($filePath))
        {
            throw new Exception("Form definition not found: " . $target);
        }

        $xml = new SimpleXMLElement(file_get_contents($filePath));
        $temp = self::ConvertFormNode($xml);

        $temp["id"] = "AuxiliumFormDefinition" . $temp["id"];

        return $temp;
    }

    private static function ConvertFormNode(SimpleXMLElement $node): array|string
    {
        $children = [];
        foreach($node->children() as $child)
        {
            $children[] = $child;
        }

        if($children === [])
        {
            return trim((string)$node);
        }

        $result = [];
        foreach($children as $child)
        {
            $name = $child->getName();

            $value = $name === 'translation'
                ? self::ConvertTranslationNode($child)
                : self::ConvertFormNode($child);

            if(in_array($name, self::FORM_LIST_ELEMENTS, true))
            {
                $result[$name][] = $value;
            }
            elseif(array_key_exists($name, $result))
            {
                if(!is_array($result[$name]) || !array_is_list($result[$name]))
                {
                    $result[$name] = [$result[$name]];
                }
                $result[$name][] = $value;
            }
            else
            {
                $result[$name] = $value;
            }
        }

        return $result;
    }

    private static function ConvertTranslationNode(SimpleXMLElement $node): array
    {
        $lang = trim((string)($node->attributes(self::XML_NAMESPACE)['lang'] ?? ''));
        if($lang === '')
        {
            $lang = trim((string)($node->attributes()['lang'] ?? ''));
        }

        return [
            'lang'  => $lang,
            '#text' => (string)$node,
        ];
    }

    public static function GetAdminConsoleNavigationTree(): array
    {
        $filePath = __DIR__ . '/../../Configuration/System/AdminConsoleNavigation.yaml';
        $fileContents = file_get_contents($filePath);
        return Yaml::parse($fileContents);
    }
    public static function GetAdminConsoleQuickActions(): array
    {
        $filePath = __DIR__ . '/../../Configuration/System/AdminConsoleQuickActions.yaml';
        $fileContents = file_get_contents($filePath);
        return Yaml::parse($fileContents);
    }
    public static function GetClientCaseViewConfiguration(): array
    {
        $filePath = __DIR__ . '/../../Configuration/System/ClientCaseView.yaml';
        $fileContents = file_get_contents($filePath);
        return Yaml::parse($fileContents);
    }

    public static function GetMergeSubjects(): array
    {
        $filePath = __DIR__ . '/../../Configuration/System/AdminConsoleObjectMergeSubjectConfig.yaml';
        $fileContents = file_get_contents($filePath);
        return Yaml::parse($fileContents);
    }
}
