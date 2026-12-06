<?php

declare(strict_types=1);

namespace Gallery\Security;

/**
 * Per-session synchroniser token. Every POST must carry it in the _csrf field
 * or the X-CSRF-Token header.
 */
final class Csrf
{
    public const FIELD = '_csrf';
    private const KEY = '_csrf_token';

    /** @var array<string, mixed> */
    private array $session;

    /**
     * @param array<string, mixed> $session Usually $_SESSION, passed by reference.
     */
    public function __construct(array &$session)
    {
        $this->session = &$session;
    }

    public function token(): string
    {
        $token = $this->session[self::KEY] ?? null;
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $this->session[self::KEY] = $token;
        }
        return $token;
    }

    public function check(mixed $submitted): bool
    {
        $token = $this->session[self::KEY] ?? null;
        return is_string($token) && is_string($submitted) && $submitted !== '' && hash_equals($token, $submitted);
    }

    public function rotate(): void
    {
        $this->session[self::KEY] = bin2hex(random_bytes(32));
    }

    public function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . e($this->token()) . '">';
    }
}
