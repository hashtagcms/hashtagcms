<?php

namespace HashtagCms\Core\Utils;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Facades\Log;

/**
 * Catches N+1 queries in HashtagCMS's own code, the PHP side of Java's spring.jpa.open-in-view=false.
 *
 * Laravel only has one global switch (Model::preventLazyLoading), so the guard turns it on with a handler that looks at
 * the model: a HashtagCMS model (HashtagCms\...) is reported, any other model is left alone and lazy-loads as usual.
 * Laravel loads the relation anyway when the handler returns, so in production a violation is only a log warning and
 * never breaks a page. In local and testing it throws, so missing with()/load() calls are found during development.
 *
 * If the host app already turned lazy-loading prevention on before HashtagCMS booted, its own models keep that
 * behaviour: its handler (or Laravel's default exception) still runs for them.
 *
 * Config: hashtagcms.lazy_loading.prevent (HASHTAGCMS_PREVENT_LAZY_LOADING, default true) turns the guard off;
 * hashtagcms.lazy_loading.action (HASHTAGCMS_LAZY_LOADING_ACTION) is auto (throw in local/testing, log elsewhere),
 * throw or log.
 */
final class LazyLoadingGuard
{
    private const NAMESPACE = 'HashtagCms\\';

    /** Warnings already written by this PHP process, so a loop logs one line per model and relation, not one per row. */
    private static array $logged = [];

    /** The handler this class registered last, and what the host app had set before HashtagCMS booted. */
    private static ?\Closure $handler = null;
    private static bool $hostPrevents = false;
    /** @var callable|null */
    private static $hostHandler = null;

    public static function register(bool $enabled, string $action, string $environment): void
    {
        if (!$enabled) {
            return;
        }

        $throw = match ($action) {
            'throw' => true,
            'log' => false,
            default => in_array($environment, ['local', 'testing'], true),
        };

        // What the host app set up itself. When the app boots again in the same process (tests, Octane), the
        // current handler is ours, so the host's setup from the first boot is kept.
        $current = self::currentHandler();
        if (self::$handler === null || $current !== self::$handler) {
            self::$hostPrevents = Model::preventsLazyLoading();
            self::$hostHandler = self::$hostPrevents ? $current : null;
        }
        $hostPrevents = self::$hostPrevents;
        $hostHandler = self::$hostHandler;

        Model::preventLazyLoading();
        Model::handleLazyLoadingViolationUsing(
            self::$handler = function (Model $model, string $relation, ?LazyLoadingViolationException $exception = null) use ($throw, $hostPrevents, $hostHandler) {
                if (!str_starts_with($model::class, self::NAMESPACE)) {
                    if (!$hostPrevents) {
                        return; // the host app did not ask for this: its models lazy-load as before
                    }
                    if ($hostHandler) {
                        return $hostHandler($model, $relation, $exception);
                    }
                    throw $exception ?? new LazyLoadingViolationException($model, $relation);
                }

                if ($throw) {
                    throw $exception ?? new LazyLoadingViolationException($model, $relation);
                }

                $key = $model::class . '::' . $relation;
                if (!isset(self::$logged[$key])) {
                    self::$logged[$key] = true;
                    Log::warning("HashtagCMS lazy loading: [{$relation}] on [" . $model::class . "]. Add it to with()/load().");
                }
            }
        );
    }

    /** The handler the host app registered before HashtagCMS booted, if any (Laravel keeps it in a protected static). */
    private static function currentHandler(): ?callable
    {
        try {
            $property = new \ReflectionProperty(Model::class, 'lazyLoadingViolationCallback');
            $handler = $property->getValue();

            return is_callable($handler) ? $handler : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
