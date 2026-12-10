<?php

use Auxilium\TwigHandling\PageBuilder;

require_once __DIR__ . '/../vendor/autoload.php';

try
{
    PageBuilder::AutoRenderUnsafe();
}
catch(Exception $e)
{
    PageBuilder::RenderInternalSystemError($e);
}
