<?php

namespace HashtagCms\Core\Attributes;

use Attribute;
use ReflectionMethod;

/**
 * Marks an admin controller method that changes data (saves, deletes, copies, uploads, reorders).
 *
 * The admin router answers GET, POST and DELETE on the same address, and Laravel checks the CSRF token only on POST and DELETE. A method that changes data and can be reached by a GET is
 * therefore one a signed-in staff member can be tricked into running by a link (the session cookie travels on a top-level GET). The router refuses GET and HEAD for every method that is
 * marked with this attribute, or that carries one of the conventional names in {@see self::BY_NAME}, before the controller runs.
 *
 * Put it on a method of your own that writes. A method that only shows a page (a form, a confirmation, a list) must not carry it: such a page is opened by a link and posts back.
 * The mark is found on the method itself or on the method it overrides, so a subclass that overrides a marked method keeps the protection.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class ChangesData
{
    /** Methods that change data by convention in every module, protected even when nobody marked them. */
    public const BY_NAME = ['store', 'update', 'destroy', 'delete', 'publish', 'unpublish', 'updateIndex'];

    public static function appliesTo(ReflectionMethod $method): bool
    {
        foreach (self::BY_NAME as $name) {
            if (strcasecmp($method->getName(), $name) === 0) {
                return true;
            }
        }

        // an override does not inherit its parent's attributes: look up the chain (and the trait the method came from)
        for ($class = $method->getDeclaringClass(); $class !== false; $class = $class->getParentClass()) {
            if ($class->hasMethod($method->getName()) && $class->getMethod($method->getName())->getAttributes(self::class) !== []) {
                return true;
            }
        }

        return false;
    }
}
