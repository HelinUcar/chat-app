<?php

declare(strict_types=1);

namespace App\Validation;

/**
 * Simple input validator. Collects errors instead of throwing on the first failure
 * so callers can return all problems in a single response.
 *
 * Usage:
 *   $v = Validator::make(['name' => $name]);
 *   $v->required('name')->maxLength('name', 200);
 *   if ($v->fails()) { return 400 with $v->errors(); }
 */
final class Validator
{
    /** @var array<string, string[]> */
    private array $errors = [];

    /** @param array<string, mixed> $data */
    private function __construct(private array $data) {}

    /** @param array<string, mixed> $data */
    public static function make(array $data): self
    {
        return new self($data);
    }

    // ── Rules ─────────────────────────────────────────────────────────────────

    /** Field must be present and non-empty after trimming. */
    public function required(string $field): self
    {
        $value = isset($this->data[$field]) ? trim((string) $this->data[$field]) : '';
        if ($value === '') {
            $this->addError($field, "'{$field}' is required and must not be empty");
        }
        return $this;
    }

    /** Field, when present, must be a string (not an array, object, number or boolean). */
    public function string(string $field): self
    {
        if (isset($this->data[$field]) && !is_string($this->data[$field])) {
            $this->addError($field, "'{$field}' must be a string");
            // Drop the value so later rules do not try to convert it.
            unset($this->data[$field]);
        }
        return $this;
    }

    /** Field must not exceed $max characters (mb_strlen). */
    public function maxLength(string $field, int $max): self
    {
        $value = isset($this->data[$field]) ? (string) $this->data[$field] : '';
        if (mb_strlen($value) > $max) {
            $this->addError($field, "'{$field}' must not exceed {$max} characters");
        }
        return $this;
    }

    /** Field must be at least $min characters. */
    public function minLength(string $field, int $min): self
    {
        $value = isset($this->data[$field]) ? trim((string) $this->data[$field]) : '';
        if (mb_strlen($value) < $min) {
            $this->addError($field, "'{$field}' must be at least {$min} characters");
        }
        return $this;
    }

    // ── Results ───────────────────────────────────────────────────────────────

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /**
     * Returns all validation errors keyed by field name.
     *
     * @return array<string, string[]>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Returns a flat list of all error messages (useful for simple single-error responses).
     *
     * @return string[]
     */
    public function messages(): array
    {
        return array_merge(...array_values($this->errors));
    }

    /** First error message, or empty string if none. */
    public function firstMessage(): string
    {
        return $this->messages()[0] ?? '';
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
