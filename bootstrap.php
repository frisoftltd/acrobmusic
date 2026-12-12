<?php

declare(strict_types=1);

/**
 * Registers the class autoloader and returns the project root.
 * Used by public/index.php and by the scripts in bin/.
 */
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require __DIR__ . '/vendor/autoload.php';
} else {
    // Hosting without Composer: load App\ classes straight from src/.
    spl_autoload_register(static function (string $class): void {
        if (str_starts_with($class, 'App\\')) {
            $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    });
}

return __DIR__;
