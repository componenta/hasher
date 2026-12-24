<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\Hash;
use InvalidArgumentException;

it('restores the same bytes from each representation for every supported algorithm', function (): void {
    foreach (hash_algos() as $algorithm) {
        $upper = strtoupper($algorithm);
        $bytes = hash($algorithm, "\0\xfftext", true);
        $hex = bin2hex($bytes);
        $base64 = base64_encode($bytes);
        $url = rtrim(strtr($base64, '+/', '-_'), '=');
        $payload = ['algorithm' => $algorithm, 'hex' => $hex];
        $hash = Hash::compute("\0\xfftext", $upper);

        expect($hash->algorithm)->toBe($algorithm)
            ->and($hash->bytes)->toBe($bytes)
            ->and($hash->length)->toBe(strlen($bytes))
            ->and($hash->bits)->toBe(strlen($bytes) * 8)
            ->and($hash->hex)->toBe($hex)
            ->and($hash->base64)->toBe($base64)
            ->and($hash->base64Url)->toBe($url)
            ->and($hash->__serialize())->toBe($payload)
            ->and(json_decode(json_encode($hash, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR))->toBe($payload)
            ->and(Hash::fromArray($payload)->equals($hash))->toBeTrue()
            ->and(Hash::fromHex($upper, strtoupper($hex))->equals($hash))->toBeTrue()
            ->and(Hash::fromBase64($upper, $base64)->equals($hash))->toBeTrue()
            ->and(Hash::fromBase64Url($upper, $url)->equals($hash))->toBeTrue();
    }
});

it('compares bytes and algorithm even when the lengths agree', function (): void {
    $hash = Hash::compute('a');
    expect($hash->equals(Hash::compute('b')))->toBeFalse()
        ->and($hash->equals(new Hash('sha3-256', $hash->bytes)))->toBeFalse()
        ->and($hash->equals(new Hash('SHA256', $hash->bytes)))->toBeTrue();
});

it('rejects invalid algorithm names and wrong byte counts', function (): void {
    $bytes = str_repeat("\0", 32);
    expect(fn () => new Hash('invalid', $bytes))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Hash('sha256', substr($bytes, 1)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Hash('sha256', $bytes . "\0"))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Hash::fromHex('sha256', '00'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Hash::fromBase64('sha256', 'AA=='))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Hash::fromBase64Url('sha256', 'AA'))->toThrow(InvalidArgumentException::class);
});

it('rejects malformed hexadecimal input without native warnings', function (string $hex): void {
    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, 0, $severity);
    }, E_WARNING);
    try {
        expect(fn () => Hash::fromHex('crc32', $hex))
            ->toThrow(InvalidArgumentException::class, 'Invalid hexadecimal hash.');
    } finally {
        restore_error_handler();
    }
})->with(['', 'abc', '0000000G', "00000000\n", "a\0b12345", ' +001234']);

it('accepts only canonical Base64 and unpadded Base64URL', function (): void {
    $value = new Hash('crc32', "\xfb\xff\xff\xff");
    expect($value->base64)->toBe('+////w==')
        ->and($value->base64Url)->toBe('-____w');

    foreach (['+////w', '+////x==', '+////w===', '-____w==', "+////w==\n", '*'] as $input) {
        expect(fn () => Hash::fromBase64('crc32', $input))->toThrow(InvalidArgumentException::class);
    }
    foreach (['-____w==', '-____x', '+////w', "-____w\n", '*'] as $input) {
        expect(fn () => Hash::fromBase64Url('crc32', $input))->toThrow(InvalidArgumentException::class);
    }
});

it('requires exactly two string fields when restoring a hash', function (array $data): void {
    expect(fn () => Hash::fromArray($data))->toThrow(InvalidArgumentException::class, 'Invalid serialized hash.');
})->with([
    'missing hex' => [['algorithm' => 'crc32']],
    'unexpected field' => [['algorithm' => 'crc32', 'hex' => '00000000', 'extra' => null]],
    'wrong key' => [['algorithm' => 'crc32', 'bytes' => '00000000']],
    'invalid algorithm type' => [['algorithm' => 123, 'hex' => '00000000']],
    'invalid hex type' => [['algorithm' => 'crc32', 'hex' => 12345678]],
    'null' => [['algorithm' => 'crc32', 'hex' => null]],
]);

it('restores a full SHA-512 value under a small PCRE budget', function (): void {
    $hex = hash('sha512', 'payload');
    $limit = ini_set('pcre.backtrack_limit', '10');
    $jit = ini_set('pcre.jit', '0');
    try {
        $hash = Hash::fromHex('sha512', $hex);
    } finally {
        ini_set('pcre.jit', $jit);
        ini_set('pcre.backtrack_limit', $limit);
    }
    expect($hash->hex)->toBe($hex);
});
