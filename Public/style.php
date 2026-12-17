<?php

use Auxilium\Enumerators\CookieKey;
use Auxilium\SessionHandling\CookieHandling;
use Auxilium\Utilities\NavigationUtilities;

require_once __DIR__ . '/../vendor/autoload.php';

$switchValue = $_GET['switch'];

if (array_key_exists("HTTP_REFERER", $_SERVER))
{
    $redirect = $_SERVER['HTTP_REFERER'];
}
else
{
    $redirect = "/";
}

if($switchValue === "large-fonts")
{
    if(CookieHandling::GetCookieValue(targetCookie: CookieKey::LARGE_FONTS) === "yes")
    {
        CookieHandling::DeleteCookie(targetCookie: CookieKey::LARGE_FONTS);
        NavigationUtilities::Redirect(target: $redirect);
    }
    else
    {
        CookieHandling::SetCookie(targetCookie: CookieKey::LARGE_FONTS, value: "yes");
        NavigationUtilities::Redirect(target: $redirect);
    }
}
elseif($switchValue === "dark-mode")
{
    if(CookieHandling::GetCookieValue(targetCookie: CookieKey::THEME) === "dark-mode")
    {
        CookieHandling::DeleteCookie(targetCookie: CookieKey::THEME);
        NavigationUtilities::Redirect(target: $redirect);
    }
    else
    {
        CookieHandling::SetCookie(targetCookie: CookieKey::THEME, value: "dark-mode");
        NavigationUtilities::Redirect(target: $redirect);
    }
}

NavigationUtilities::Redirect(target: $redirect);
