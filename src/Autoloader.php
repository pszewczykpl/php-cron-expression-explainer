<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer;

final class Autoloader
{
    public const string NAMESPACE_PREFIX = 'Pszewczyk\\CronExplainer\\';

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        spl_autoload_register(static function (string $class): void {
            if (!str_starts_with($class, self::NAMESPACE_PREFIX)) {
                return;
            }

            $relative = substr($class, strlen(self::NAMESPACE_PREFIX));
            $file = __DIR__ . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        });

        self::$registered = true;
    }
}
