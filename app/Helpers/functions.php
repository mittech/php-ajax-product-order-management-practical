<?php

declare(strict_types=1);

spl_autoload_register(static function (string $className): void {
    $prefix = 'App\\';
    if (strncmp($className, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relativeClass = substr($className, strlen($prefix));
    $file = dirname(__DIR__) . DIRECTORY_SEPARATOR
        . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

use App\Core\ApiException;
use App\Core\Response;

/**
 * Resolve an absolute path relative to the project root.
 */
function appPath(string $relativePath = ''): string
{
    $root = dirname(__DIR__, 2);
    if ($relativePath === '') {
        return $root;
    }

    return $root . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath), DIRECTORY_SEPARATOR);
}

/**
 * Log an exception safely to the server log file without exposing details to clients.
 */
function logException(\Throwable $exception, string $context = ''): void
{
    $logDir = appPath('storage/logs');
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }

    $logFile = $logDir . DIRECTORY_SEPARATOR . 'app.log';
    $timestamp = date('Y-m-d H:i:s');
    $prefix = $context !== '' ? "[{$context}] " : '';
    $entry = sprintf(
        "[%s] %s%s: %s in %s:%d\nStack trace:\n%s\n\n",
        $timestamp,
        $prefix,
        get_class($exception),
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine(),
        $exception->getTraceAsString()
    );

    @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
}

/**
 * Parse JSON request body or fallback to POST parameters.
 *
 * @return array<string, mixed>
 * @throws ApiException When the JSON payload is malformed.
 */
function getRequestInput(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $rawBody = file_get_contents('php://input');

    if ($rawBody !== false && trim($rawBody) !== '') {
        if (stripos($contentType, 'application/json') !== false || str_starts_with(ltrim($rawBody), '{') || str_starts_with(ltrim($rawBody), '[')) {
            $decoded = json_decode($rawBody, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                throw ApiException::badRequest('Invalid JSON request payload.');
            }
            return $decoded;
        }
    }

    return $_POST;
}

/**
 * Execute an API endpoint handler with centralized exception handling and JSON responses.
 */
function handleApiRequest(callable $handler, string $context = 'API'): void
{
    try {
        $handler();
    } catch (ApiException $e) {
        Response::error($e->getMessage(), $e->getStatusCode(), $e->getErrors());
    } catch (\PDOException $e) {
        logException($e, $context . ' [PDO]');
        Response::error('A database error occurred while processing your request.', 500);
    } catch (\Throwable $e) {
        logException($e, $context);
        Response::error('An unexpected server error occurred. Please try again later.', 500);
    }
}
