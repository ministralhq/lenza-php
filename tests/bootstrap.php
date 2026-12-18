<?php

declare(strict_types=1);

// Composer's autoloader when installed; otherwise a small PSR-4 loader, so the tests also run with any phpunit.
$composer = __DIR__ . '/../vendor/autoload.php';
if (is_file($composer)) {
    require $composer;

    return;
}

spl_autoload_register(static function (string $class): void {
    foreach (['Lenza\\Tests\\' => __DIR__ . '/', 'Lenza\\' => __DIR__ . '/../src/'] as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
