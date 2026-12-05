<?php

namespace HashtagCms\Core\Contracts;

/**
 * Marks a class whose public methods may be named in a Custom module's "Data Handler" (Class@method).
 *
 * The handler is called as $handler->method($module, $args) and should return an array (or something
 * that converts to one). With hashtagcms.custom_module_strict on, only classes that implement this
 * interface are called; other classes are refused and logged.
 */
interface CustomModuleHandler
{
}
