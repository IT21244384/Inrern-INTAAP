<?php
declare(strict_types=1);

namespace Vms;

/** Collects field errors; the API returns them in meta.errors. */
final class Validator
{
    /** @var array<string,string> */
    private array $errors = [];

    public function required(string $field, string $value, string $message): self
    {
        if ($value === '' && !isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function oneOf(string $field, string $value, array $allowed, string $message): self
    {
        if ($value !== '' && !in_array($value, $allowed, true) && !isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function length(string $field, string $value, int $min, int $max, string $message): self
    {
        $len = mb_strlen($value);
        if ($value !== '' && ($len < $min || $len > $max) && !isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function email(string $field, string $value, string $message): self
    {
        if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false && !isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function pattern(string $field, string $value, string $regex, string $message): self
    {
        if ($value !== '' && !preg_match($regex, $value) && !isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function date(string $field, string $value, string $message): self
    {
        if ($value !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$d || $d->format('Y-m-d') !== $value) {
                $this->errors[$field] ??= $message;
            }
        }
        return $this;
    }

    public function add(string $field, string $message): self
    {
        $this->errors[$field] ??= $message;
        return $this;
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function failIfInvalid(): void
    {
        if ($this->errors) {
            $n = count($this->errors);
            Api::fail(sprintf('Fix %d field%s and try again.', $n, $n === 1 ? '' : 's'), 422, $this->errors);
        }
    }
}
