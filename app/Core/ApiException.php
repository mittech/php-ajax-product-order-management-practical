<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Domain/API exception carrying an HTTP status code and optional field errors.
 */
class ApiException extends RuntimeException
{
    private int $statusCode;

    /** @var array<string, string> */
    private array $errors;

    /**
     * @param array<string, string> $errors
     */
    public function __construct(string $message, int $statusCode = 400, array $errors = [])
    {
        parent::__construct($message, $statusCode);
        $this->statusCode = $statusCode;
        $this->errors = $errors;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @param array<string, string> $errors
     */
    public static function validation(array $errors, string $message = 'Validation failed.'): self
    {
        return new self($message, 422, $errors);
    }

    public static function badRequest(string $message): self
    {
        return new self($message, 400);
    }

    public static function notFound(string $message = 'Resource not found.'): self
    {
        return new self($message, 404);
    }

    public static function methodNotAllowed(string $expectedMethod): self
    {
        return new self("Method not allowed. Expected {$expectedMethod}.", 405);
    }
}
