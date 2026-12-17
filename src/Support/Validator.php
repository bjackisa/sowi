<?php
declare(strict_types=1);

namespace Sowi\Support;

use Sowi\Http\Response;

/** Collects field errors (dot paths) and aborts with a 422 envelope. */
final class Validator
{
    /** @var array<string,string> */
    private array $errors = [];

    public function add(string $field, string $message): self
    {
        $this->errors[$field] ??= $message;
        return $this;
    }

    public function check(bool $ok, string $field, string $message): self
    {
        return $ok ? $this : $this->add($field, $message);
    }

    public function fails(): bool
    {
        return (bool) $this->errors;
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function abortIfFailed(): void
    {
        if ($this->errors) {
            Response::invalid($this->errors);
        }
    }

    public static function clean(mixed $v, int $max = 255): string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
        return mb_substr($v, 0, $max);
    }
}
