<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use function in_array;
use function strtr;

final class Hash implements \Stringable, \JsonSerializable
{
    /** @var array<string, int> Digest lengths for supported algorithms only. */
    private static array $lengths = [];

    public readonly string $algorithm;
    public readonly string $bytes;
    public string $hex { get => bin2hex($this->bytes); }
    public string $base64 { get => base64_encode($this->bytes); }
    public string $base64Url { get => self::encodeBase64Url($this->bytes); }
    public int $length { get => strlen($this->bytes); }
    public int $bits { get => $this->length * 8; }

    public function __construct(string $algorithm, string $bytes)
    {
        $algorithm = strtolower($algorithm);
        if (!isset(self::$lengths[$algorithm])) {
            if (!in_array($algorithm, hash_algos(), true)) {
                throw new \InvalidArgumentException('Unsupported hash algorithm.');
            }
            self::$lengths[$algorithm] = strlen(hash($algorithm, '', true));
        }
        if (strlen($bytes) !== self::$lengths[$algorithm]) {
            throw new \InvalidArgumentException('Invalid hash length.');
        }
        $this->algorithm = $algorithm;
        $this->bytes = $bytes;
    }

    public static function fromHex(string $algorithm, string $hex): self
    {
        $length = strlen($hex);
        if ($length === 0 || $length % 2 !== 0 || strspn($hex, '0123456789abcdefABCDEF') !== $length) {
            throw new \InvalidArgumentException('Invalid hexadecimal hash.');
        }
        $bytes = hex2bin($hex);
        if ($bytes === false) {
            throw new \InvalidArgumentException('Invalid hexadecimal hash.');
        }
        return new self($algorithm, $bytes);
    }

    public static function compute(
        string $data,
        string $algorithm = 'sha256',
    ): self {
        return new self(
            $algorithm,
            hash($algorithm, $data, true),
        );
    }

    public static function fromBase64(string $algorithm, string $value): self
    {
        $bytes = base64_decode($value, true);
        if ($bytes === false || base64_encode($bytes) !== $value) {
            throw new \InvalidArgumentException('Invalid canonical Base64 hash.');
        }
        return new self($algorithm, $bytes);
    }

    public static function fromBase64Url(string $algorithm, string $value): self
    {
        $bytes = base64_decode(strtr($value, '-_', '+/'), true);
        if ($bytes === false || self::encodeBase64Url($bytes) !== $value) {
            throw new \InvalidArgumentException('Invalid canonical Base64URL hash.');
        }
        return new self($algorithm, $bytes);
    }

    private static function encodeBase64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public function equals(self $other): bool
    {
        return $this->algorithm === $other->algorithm && hash_equals($this->bytes, $other->bytes);
    }

    public function __toString(): string
    {
        return $this->hex;
    }

    /** @return array{algorithm: string, hex: string} */
    public function jsonSerialize(): array
    {
        return ['algorithm' => $this->algorithm, 'hex' => $this->hex];
    }

    /** @return array{algorithm: string, hex: string} */
    public function __serialize(): array
    {
        return $this->jsonSerialize();
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        if (count($data) !== 2
            || !isset($data['algorithm'], $data['hex'])
            || !is_string($data['algorithm'])
            || !is_string($data['hex'])) {
            throw new \InvalidArgumentException('Invalid serialized hash.');
        }

        return self::fromHex($data['algorithm'], $data['hex']);
    }

    /** @param array<mixed> $data */
    public function __unserialize(array $data): void
    {
        if (isset($this->algorithm) || isset($this->bytes)) {
            throw new \LogicException('Hash is already initialized.');
        }

        $hash = self::fromArray($data);
        $this->algorithm = $hash->algorithm;
        $this->bytes = $hash->bytes;
    }
}
