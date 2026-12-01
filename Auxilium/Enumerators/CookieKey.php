<?php

namespace Auxilium\Enumerators;

/**
 * String backed enumerator for cookie keys.
 */
enum CookieKey: string
{
    case LANGUAGE = "language";
    case SESSION_KEY = "session_key";
    case THEME = "theme";
    case LARGE_FONTS = "large_fonts";


    case ACCESS_TOKEN = "access_token";
    case REFRESH_TOKEN = "refresh_token";
}
