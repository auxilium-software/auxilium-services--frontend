<?php

namespace Auxilium\Utilities;

final class AdminConsoleUtilities
{
    private const string CONSOLE_ROOT = '/admin-console';

    public static function GrabVariablesToPassIntoTwig(): array
    {
        $navigationTree = ConfigurationUtilities::GetAdminConsoleNavigationTree();
        $currentUri = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

        // the current item is the one whose href is the longest path-prefix of the current URI,
        // so virtual pages (e.g. a single user under user management) still light up their parent link
        $hrefMap = [];
        self::collectHrefs($navigationTree, $hrefMap);
        $currentHref = self::findDeepestMatchingHref(array_keys($hrefMap), $currentUri);

        // annotate each node with 'Current' (it is the current page) and 'Active' (it or a descendant is)
        self::annotateActiveState($navigationTree, $currentHref);

        // build breadcrumbs from all items whose href is a path-prefix of the current URI
        $breadcrumbs = self::buildBreadcrumbs($navigationTree, $currentUri);

        return [
            ...self::GetNotFoundContext(),
            'NavigationTree' => $navigationTree,
            'Breadcrumbs' => $breadcrumbs,
        ];
    }

    private static function findDeepestMatchingHref(array $normalisedHrefs, string $currentUri): ?string
    {
        $bestMatch = null;
        $bestLength = -1;

        foreach ($normalisedHrefs as $normalisedHref)
        {
            // the console root (dashboard) prefixes every page, so it only counts on an exact match
            $allowPrefix = $normalisedHref !== self::CONSOLE_ROOT;

            $length = strlen($normalisedHref);
            if (
                $length > $bestLength &&
                ($normalisedHref === $currentUri || ($allowPrefix && str_starts_with($currentUri, $normalisedHref . '/')))
            )
            {
                $bestMatch = $normalisedHref;
                $bestLength = $length;
            }
        }

        return $bestMatch;
    }

    private static function annotateActiveState(array &$items, ?string $currentHref): bool
    {
        $anyActive = false;

        foreach ($items as &$item)
        {
            $childActive = false;
            if (!empty($item['Children']))
            {
                $childActive = self::annotateActiveState($item['Children'], $currentHref);
            }

            $itemHref = isset($item['HREF']) ? rtrim($item['HREF'], '/') : null;

            // headers carry an HREF for breadcrumbs only, so they are never the current page
            $isCurrent = ($item['Type'] ?? null) !== 'Header'
                && $currentHref !== null
                && $itemHref === $currentHref;

            $item['Current'] = $isCurrent;
            $item['Active'] = $isCurrent || $childActive;

            if ($item['Active'])
            {
                $anyActive = true;
            }
        }
        unset($item);

        return $anyActive;
    }

    private static function buildBreadcrumbs(array $navigationTree, string $currentUri): array
    {
        $hrefMap = [];
        self::collectHrefs($navigationTree, $hrefMap);

        $breadcrumbs = [];
        foreach ($hrefMap as $normalizedHref => $item)
        {
            if (
                $normalizedHref === $currentUri ||
                str_starts_with($currentUri, $normalizedHref . '/')
            )
            {
                $breadcrumbs[] = [
                    'Label' => $item['Label'],
                    'HREF'  => $item['HREF'],
                ];
            }
        }

        usort($breadcrumbs, static fn($a, $b) => strlen($a['HREF']) <=> strlen($b['HREF']));

        return $breadcrumbs;
    }

    /**
     * flattens the entire navigation tree into a map of normalised-href -> item for quick prefix lookups.
     */
    private static function collectHrefs(array $items, array &$hrefMap): void
    {
        foreach ($items as $item)
        {
            if (!empty($item['HREF']))
            {
                $hrefMap[rtrim($item['HREF'], '/')] = $item;
            }
            if (!empty($item['Children']))
            {
                self::collectHrefs($item['Children'], $hrefMap);
            }
        }
    }








    private static function collectNavigableItems(array $items): array
    {
        $result = [];
        foreach ($items as $item) {
            if (!empty($item['HREF']) && !empty($item['Label'])) {
                $result[] = [
                    'Label' => $item['Label'],
                    'HREF' => $item['HREF'],
                    'Icon' => $item['Icon'] ?? null,
                    'Type' => $item['Type'] ?? null,
                ];
            }
        }
        return $result;
    }

    public static function GetNotFoundContext(): array
    {
        $navigationTree = ConfigurationUtilities::GetAdminConsoleNavigationTree();
        $currentUri = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

        // flatten every item with an HREF
        $hrefMap = [];
        self::collectHrefs($navigationTree, $hrefMap);

        // find the deepest ancestor whose HREF is a prefix of the current URI
        $bestMatch = null;
        $bestLength = -1;

        foreach ($hrefMap as $normalizedHref => $item)
        {
            $len = strlen($normalizedHref);
            if (
                $len > $bestLength &&
                ($normalizedHref === $currentUri || str_starts_with($currentUri, $normalizedHref . '/'))
            )
            {
                $bestMatch = $item;
                $bestLength = $len;
            }
        }

        // gather navigable suggestions from that node's children, or fall back to the top-level items
        $suggestions = [];
        $parentLabel = null;
        $parentHref = null;

        if ($bestMatch !== null)
        {
            $parentLabel = $bestMatch['Label'] ?? null;
            $parentHref = $bestMatch['HREF'] ?? null;

            if (!empty($bestMatch['Children']))
            {
                $suggestions = self::collectNavigableItems($bestMatch['Children']);
            }
        }

        // if the matched node has no children (it's a leaf, or the root with no children),
        // walk up one URI segment and try its siblings
        if (empty($suggestions) && $bestMatch !== null)
        {
            $parentPath = dirname($bestMatch['HREF'] ?? '');
            if (isset($hrefMap[rtrim($parentPath, '/')]))
            {
                $grandparent = $hrefMap[rtrim($parentPath, '/')];
                $parentLabel = $grandparent['Label'] ?? null;
                $parentHref = $grandparent['HREF'] ?? null;
                if (!empty($grandparent['Children']))
                {
                    $suggestions = self::collectNavigableItems($grandparent['Children']);
                }
            }
        }

        // ultimate fallback: top-level navigable items
        if (empty($suggestions))
        {
            $parentLabel = null;
            $parentHref = null;
            $suggestions = self::collectNavigableItems($navigationTree);
        }

        return [
            'RequestedUri' => $_SERVER['REQUEST_URI'],
            'ParentLabel' => $parentLabel,
            'ParentHref' => $parentHref,
            'Suggestions' => $suggestions,
        ];
    }
}
