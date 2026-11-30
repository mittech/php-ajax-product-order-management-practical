<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Standardized JSON API response emitter.
 */
class Response
{
    /**
     * Send a JSON success response and terminate execution.
     */
    public static function success(string $message, mixed $data = null, int $statusCode = 200): never
    {
        $payload = [
            'success' => true,
            'message' => $message,
        ];

        if ($data !== null) {
            $payload['data'] = $data;
        }

        self::send($payload, $statusCode);
    }

    /**
     * Send a JSON error response and terminate execution.
     *
     * @param array<string, string> $errors
     */
    public static function error(string $message, int $statusCode = 400, array $errors = []): never
    {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        self::send($payload, $statusCode);
    }

    /**
     * Emit JSON headers and encoded body.
     *
     * @param array<string, mixed> $payload
     */
    private static function send(array $payload, int $statusCode): never
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
