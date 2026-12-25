<?php
namespace TerrariZ\Utils;

final class CrashHandler
{
    public static function register(): void
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            // Respect @-suppressed calls (e.g., non-blocking socket accept/read/write hiccups).
            if ((error_reporting() & $severity) === 0) {
                return true;
            }
            Logger::log('error', "PHP ERROR: {$message} ({$file}:{$line})");
            return true;
        });

        set_exception_handler(static function (\Throwable $e): void {
            Logger::log(
                'error',
                'UNCAUGHT ' . get_class($e) . ": {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})"
            );
        });
    }
}
