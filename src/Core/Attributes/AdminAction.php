<?php

namespace HashtagCms\Core\Attributes;

use Attribute;
use ReflectionMethod;

/**
 * Names the permission an admin controller method needs, such as `download` or `export`.
 *
 * The admin router checks it before the method runs, through the same policy as `checkPolicy()`, `@can` and
 * `$this->authorize()`: the module must be granted to the user, a read-only grant allows only the actions in
 * `hashtagcmsadmin.permissions.readonly_actions`, and the user's role must hold the permission. A refused check is a 403.
 *
 *     #[AdminAction('download')]
 *     public function export() { ... }
 *
 * The permission is a row in the `permissions` table (Admin > Permissions), given to roles in Admin > Roles rights.
 * The mark is found on the method itself or on the method it overrides, as with {@see ChangesData}.
 * A method without the mark is checked by the controller itself, as before.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class AdminAction
{
    public function __construct(public string $permission)
    {
    }

    /** The permission named on the method (or on the method it overrides), or null when it has none. */
    public static function of(ReflectionMethod $method): ?string
    {
        for ($class = $method->getDeclaringClass(); $class !== false; $class = $class->getParentClass()) {
            if (! $class->hasMethod($method->getName())) {
                continue;
            }
            $attributes = $class->getMethod($method->getName())->getAttributes(self::class);
            if ($attributes !== []) {
                return $attributes[0]->newInstance()->permission;
            }
        }

        return null;
    }
}
