<?php
declare(strict_types=1);

require __DIR__ . '/Database.php';
require __DIR__ . '/Api.php';
require __DIR__ . '/Validator.php';
require __DIR__ . '/Form.php';
require __DIR__ . '/Entities.php';
require __DIR__ . '/Records.php';
require __DIR__ . '/Po.php';
require __DIR__ . '/Fleet.php';
require __DIR__ . '/Users.php';

date_default_timezone_set('Europe/London');

// Any uncaught error becomes a JSON 500 instead of an HTML stack trace.
set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    Vms\Api::fail('Something went wrong on our side. Please try again.', 500);
});
set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

if (!is_file(Vms\Database::path())) {
    Vms\Api::fail('The database has not been created yet. Run "npm run db:seed".', 503);
}
