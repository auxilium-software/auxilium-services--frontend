<?php

namespace Auxilium\SessionHandling;

use Auxilium\Enumerators\CookieKey;
use Auxilium\Utilities\ConfigurationUtilities;
use Auxilium\Utilities\SystemSettingsUtilities;
use Exception;

final class CookieHandling
{
    /**
     * Used for getting a cookie from the client with an optional fallback value.
     *
     * @param CookieKey $targetCookie Which cookie to get.
     * @param string $default A fallback value, this will be returned if the cookie does not exist.
     * @return string Either the cookie's value, or the fallback value.
     */
    public static function GetCookieValue(CookieKey $targetCookie, string $default = ''): string
    {
        return $_COOKIE[$targetCookie->value] ?? $default;
    }

    /**
     * Used for deleting a cookie from the client.
     *
     * @param CookieKey $targetCookie Which cookie to delete.
     * @return bool Whether it was successful.
     * @throws Exception Will be thrown if there was an issue with the config file.
     */
    public static function DeleteCookie(CookieKey $targetCookie): bool
    {
        unset($_COOKIE[$targetCookie->value]);

        return setcookie($targetCookie->value, '', self::BuildOptions(
            expires: time() - 86400 * 2,
            httpOnly: true,
        ));
    }

    /**
     * Used for creating or updating the value of a cookie.
     *
     * Cookies are HttpOnly by default, so page scripts can never read them.
     * Nothing in the portal's JavaScript reads cookies; only pass false for a cookie a script genuinely needs.
     *
     * @param CookieKey $targetCookie What cookie to create/update.
     * @param string $value The data to store within the cookie.
     * @param bool $httpOnly Whether to hide the cookie from page scripts.
     * @return bool Whether it was successful.
     * @throws Exception Will be thrown if there was an issue with the config file.
     */
    public static function SetCookie(CookieKey $targetCookie, string $value, bool $httpOnly = true): bool
    {
        $_COOKIE[$targetCookie->value] = $value;

        return setcookie($targetCookie->value, $value, self::BuildOptions(
            expires: time() + self::GetCookieTTL($targetCookie),
            httpOnly: $httpOnly,
        ));
    }

    /**
     * Shared cookie attributes.
     * SameSite=Lax stops other sites from making signed-in POST, PUT, PATCH or DELETE requests to the portal.
     */
    private static function BuildOptions(int $expires, bool $httpOnly): array
    {
        $options = [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => true,
            'httponly' => $httpOnly,
            'samesite' => 'Lax',
        ];

        $domain = SystemSettingsUtilities::GetFqdn();
        if (is_string($domain) && $domain !== '')
        {
            $options['domain'] = $domain;
        }

        return $options;
    }

    /**
     * An abstraction function used for grabbing the TTL of a cookie.
     *
     * @param CookieKey $targetCookie Which cookie we're querying about.
     * @return int What that specific cookie's TTL should be.
     */
    private static function GetCookieTTL(CookieKey $targetCookie): int
    {
        return match ($targetCookie)
        {
            CookieKey::ACCESS_TOKEN     => 60 * ConfigurationUtilities::GetUserConfiguration()["JWT"]["AccessTokenExpirationInMinutes"],

            // 48 hours
            CookieKey::SESSION_KEY      => (60 * 60 * 48),

            // 30 days
            CookieKey::LARGE_FONTS,
            CookieKey::THEME,
            CookieKey::LANGUAGE         => (60 * 60 * 24 * 30),

            CookieKey::REFRESH_TOKEN    => 60 * 60 * 24 * ConfigurationUtilities::GetUserConfiguration()["JWT"]["RefreshTokenExpirationInDays"],

            default                     => 0,
        };
    }
}
