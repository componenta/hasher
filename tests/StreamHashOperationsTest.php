<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\StreamHashOperations;
use LogicException;
use RuntimeException;

/**
 * The shared cross-package kernel is exercised with actual native resources.
 * These checks do not depend on its internal dispatch strategy.
 */
final class HashReadFailureStream
{
    public mixed $context;
    public static bool $fail = false;
    public static int $reads = 0;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_eof(): bool
    {
        return false;
    }

    public function stream_read(int $count): string|false
    {
        ++self::$reads;
        return self::$fail ? false : '';
    }
}

it('hashes the remaining bytes of a borrowed native resource without moving it backwards or closing it', function (int $size): void {
    $payload = substr(str_repeat("a\0\xffb", intdiv($size, 4) + 1), 0, $size);
    $stream = fopen('php://memory', 'w+b');
    expect(is_resource($stream))->toBeTrue();
    try {
        expect(fwrite($stream, $payload))->toBe($size);
        $position = min(3, $size);
        fseek($stream, $position);
        $context = hash_init('sha256');
        $calls = 0;
        StreamHashOperations::update(
            $context, 31, $stream,
            static function (string $message) use (&$calls): LogicException {
                ++$calls;
                return new LogicException($message);
            },
        );
        expect(hash_final($context))->toBe(hash('sha256', substr($payload, $position)));
        expect(ftell($stream))->toBe($size);
        expect(is_resource($stream))->toBeTrue();
        expect($calls)->toBe(0);
    } finally {
        fclose($stream);
    }
})->with([0, 1, 31, 32, 8193]);

it('uses the consumer failure factory for failed and nonprogressing native reads', function (bool $fail): void {
    $scheme = 'componentahashreadfailure';
    expect(stream_wrapper_register($scheme, HashReadFailureStream::class))->toBeTrue();
    HashReadFailureStream::$fail = $fail;
    HashReadFailureStream::$reads = 0;
    $stream = fopen($scheme . '://data', 'rb');
    expect(is_resource($stream))->toBeTrue();
    $cause = new LogicException('Consumer classified failure.');
    $calls = 0;
    $reason = null;
    try {
        $context = hash_init('sha256');
        try {
            StreamHashOperations::update($context, 31, $stream, static function (string $message) use ($cause, &$calls, &$reason): LogicException {
                ++$calls;
                $reason = $message;
                return $cause;
            });
            $this->fail('Expected native read failure.');
        } catch (LogicException $failure) {
            expect($failure)->toBe($cause);
        }
        expect($reason)->toBe($fail ? 'Unable to read stream content.' : 'Stream read made no progress before EOF.');
        expect($calls)->toBe(1);
        expect(HashReadFailureStream::$reads)->toBe(1);
        expect(hash_final($context))->toBe(hash('sha256', ''));
        expect(is_resource($stream))->toBeTrue();
    } finally {
        fclose($stream);
        stream_wrapper_unregister($scheme);
    }
})->with([false, true]);


it('extends an existing hash context across native and PSR sources without taking ownership', function (): void {
    $stream = fopen('php://memory', 'w+b');
    expect(is_resource($stream))->toBeTrue();
    try {
        expect(fwrite($stream, "skipnative\0"))->toBe(11);
        fseek($stream, 4);
        $psr = $this->createMock(\Psr\Http\Message\StreamInterface::class);
        $psr->expects($this->never())->method('rewind');
        $psr->expects($this->never())->method('seek');
        $psr->expects($this->never())->method('close');
        $psr->expects($this->never())->method('detach');
        $psr->expects($this->exactly(3))->method('eof')->willReturnOnConsecutiveCalls(false, false, true);
        $psr->expects($this->exactly(2))->method('read')->with(3)->willReturnOnConsecutiveCalls("\xffps", 'r');
        $context = hash_init('sha256');
        hash_update($context, 'prefix:');
        StreamHashOperations::update($context, 3, $stream);
        StreamHashOperations::update($context, 3, $psr);
        expect(hash_final($context))->toBe(hash('sha256', "prefix:native\0\xffpsr"));
        expect(ftell($stream))->toBe(11);
        expect(is_resource($stream))->toBeTrue();
    } finally {
        fclose($stream);
    }
});

it('does not add an invalid PSR block to an existing context and preserves the consumer failure', function (): void {
    $psr = $this->createMock(\Psr\Http\Message\StreamInterface::class);
    $psr->expects($this->exactly(2))->method('eof')->willReturn(false);
    $psr->expects($this->exactly(2))->method('read')->with(3)->willReturnOnConsecutiveCalls("a\0", 'long');
    $psr->expects($this->never())->method('rewind');
    $psr->expects($this->never())->method('close');
    $context = hash_init('sha256');
    hash_update($context, 'prefix:');
    $cause = new LogicException('Consumer classified oversized read.');
    $calls = 0;
    try {
        StreamHashOperations::update($context, 3, $psr, static function (string $message) use ($cause, &$calls): LogicException {
            ++$calls;
            expect($message)->toBe('Stream returned more bytes than requested.');
            return $cause;
        });
        $this->fail('Expected oversized read to fail.');
    } catch (LogicException $error) {
        expect($error)->toBe($cause);
    }
    expect($calls)->toBe(1);
    expect(hash_final($context))->toBe(hash('sha256', "prefix:a\0"));
});
