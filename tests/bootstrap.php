<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

// Turn every notice, warning and deprecation into a test failure
set_error_handler(static function(int $severity, string $message, string $file, int $line): bool {
    if(!(error_reporting() & $severity) || !str_starts_with($file, dirname(__DIR__).'/src/')) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

// The session must start before PHPUnit prints anything
session_save_path(sys_get_temp_dir());
session_start(['use_cookies' => 0, 'cache_limiter' => '']);
register_shutdown_function('session_destroy');
