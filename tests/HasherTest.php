<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\Hash;
use Componenta\Stdlib\Hasher;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

it('hashes strings', function (): void {
    $hasher = new Hasher();

    $hash = $hasher->hash('content');
    expect($hash)->toBeInstanceOf(Hash::class)
        ->and($hash->algorithm)->toBe('sha256')
        ->and($hash->bytes)->toBe(hash('sha256', 'content', true))
        ->and((string) $hash)->toBe(hash('sha256', 'content'));
});

it('round trips a hash without allowing a second initialization', function (): void {
    $hash = (new Hasher('SHA256'))->hash("a\0\xff");
    $copy = unserialize(serialize($hash), ['allowed_classes' => [Hash::class]]);

    expect($copy)->toBeInstanceOf(Hash::class)
        ->and($copy->equals($hash))->toBeTrue()
        ->and($copy->algorithm)->toBe('sha256')
        ->and(fn () => $copy->__unserialize($hash->__serialize()))->toThrow(\LogicException::class);
});

it('hashes streams and rewinds them after hashing', function (): void {
    $stream = new StringStream('content');
    $stream->read(3);

    $hasher = new Hasher();

    expect($hasher->hash($stream)->hex)->toBe(hash('sha256', 'content'))
        ->and($stream->tell())->toBe(0);
});

it('exposes algorithm and returns changed copies', function (): void {
    $hasher = new Hasher('sha256');
    $sha1 = $hasher->withAlgorithm('sha1');

    expect($hasher->algorithm)->toBe('sha256')
        ->and($sha1)->not->toBe($hasher)
        ->and($sha1->algorithm)->toBe('sha1')
        ->and($sha1->hash('content')->hex)->toBe(hash('sha1', 'content'));
});

it('leaves the borrowed stream open at the failure position when a read throws', function (): void {
    $position = 5;
    $failure = new RuntimeException('second read failed');
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->once())->method('rewind')->willReturnCallback(
        static function () use (&$position): void {
            $position = 0;
        },
    );
    $stream->expects($this->never())->method('close');
    $stream->expects($this->never())->method('detach');
    $stream->method('tell')->willReturnCallback(static function () use (&$position): int {
        return $position;
    });
    $stream->method('eof')->willReturn(false);
    $stream->expects($this->exactly(2))->method('read')->with(8192)->willReturnCallback(
        static function () use (&$position, $failure): string {
            if ($position === 2) {
                throw $failure;
            }
            $position = 2;
            return "a\0";
        },
    );

    try {
        (new Hasher())->hash($stream);
        $this->fail('Expected the stream read to fail.');
    } catch (RuntimeException $observed) {
        expect($observed)->toBe($failure);
    }

    expect($stream->tell())->toBe(2);
});

it('rejects an empty read before EOF without retrying or returning a partial digest', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->once())->method('rewind');
    $stream->expects($this->exactly(2))->method('read')->with(8192)
        ->willReturnOnConsecutiveCalls('prefix', '');
    $stream->method('eof')->willReturn(false);

    expect(fn () => (new Hasher())->hash($stream))
        ->toThrow(RuntimeException::class, 'Stream read made no progress before EOF.');
});

it('hashes short binary reads and accepts an empty read that establishes EOF', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->exactly(2))->method('rewind');
    $stream->expects($this->exactly(3))->method('read')->with(8192)
        ->willReturnOnConsecutiveCalls("a\0", "\xffb", '');
    $stream->method('eof')->willReturnOnConsecutiveCalls(false, false, false, true);

    expect((new Hasher())->hash($stream)->bytes)->toBe(hash('sha256', "a\0\xffb", true));
});

it('rejects reads larger than requested', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->once())->method('rewind');
    $stream->method('eof')->willReturn(false);
    $stream->expects($this->once())->method('read')->with(8192)
        ->willReturn(str_repeat('a', 8193));

    expect(fn () => (new Hasher())->hash($stream))
        ->toThrow(RuntimeException::class, 'Stream returned more bytes than requested.');
});

it('hashes empty streams and rewinds them on success', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->exactly(2))->method('rewind');
    $stream->expects($this->never())->method('read');
    $stream->method('eof')->willReturn(true);

    expect((new Hasher())->hash($stream)->hex)->toBe(hash('sha256', ''));
});

it('hashes content across exact and partial block boundaries for multiple algorithms', function (): void {
    foreach ([8191, 8192, 8193, 16384, 16385] as $size) {
        $content = substr(str_repeat("a\0\xff0", intdiv($size, 4) + 1), 0, $size);
        foreach (['sha256', 'sha512', 'sha1'] as $algorithm) {
            $stream = new StringStream($content);
            $stream->seek(17);
            $hasher = new Hasher($algorithm);
            expect($hasher->hash($stream)->equals($hasher->hash($content)))->toBeTrue()
                ->and($stream->tell())->toBe(0);
            expect($hasher->hash($stream)->hex)->toBe(hash($algorithm, $content))
                ->and($stream->tell())->toBe(0);
        }
    }
});

it('preserves exceptions from initial rewind, EOF check, read and final rewind', function (string $stage): void {
    $failure = new RuntimeException($stage);
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    if ($stage === 'initial rewind') {
        $stream->expects($this->once())->method('rewind')->willThrowException($failure);
        $stream->expects($this->never())->method('read');
    } elseif ($stage === 'final rewind') {
        $stream->expects($this->exactly(2))->method('rewind')->willReturnCallback(
            static function () use ($failure): void {
                static $count = 0;
                if (++$count === 2) {
                    throw $failure;
                }
            },
        );
        $stream->method('eof')->willReturnOnConsecutiveCalls(false, true);
        $stream->expects($this->once())->method('read')->willReturn('0');
    } else {
        $stream->expects($this->once())->method('rewind');
        if ($stage === 'eof') {
            $stream->method('eof')->willThrowException($failure);
            $stream->expects($this->never())->method('read');
        } else {
            $stream->method('eof')->willReturn(false);
            $stream->expects($this->once())->method('read')->willThrowException($failure);
        }
    }

    $observed = null;
    try {
        (new Hasher())->hash($stream);
    } catch (RuntimeException $error) {
        $observed = $error;
    }
    expect($observed)->toBe($failure);
})->with(['initial rewind', 'eof', 'read', 'final rewind']);

it('rejects an unsupported hash algorithm for both input types', function (): void {
    $hasher = new Hasher('not-a-hash-algorithm');
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->once())->method('rewind');
    $stream->expects($this->never())->method('read');
    expect(fn () => $hasher->hash('content'))->toThrow(\ValueError::class)
        ->and(fn () => $hasher->hash($stream))->toThrow(\ValueError::class);
});

it('rejects a stalled read even before the first byte without closing the stream', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->once())->method('rewind');
    $stream->expects($this->once())->method('read')->with(8192)->willReturn('');
    $stream->method('eof')->willReturn(false);
    $stream->expects($this->never())->method('close');

    expect(fn () => (new Hasher())->hash($stream))
        ->toThrow(RuntimeException::class, 'Stream read made no progress before EOF.');
});

it('rejects unreadable streams before inspecting EOF or moving the cursor', function (bool $eof): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->expects($this->once())->method('isReadable')->willReturn(false);
    $stream->expects($this->never())->method('rewind');
    $stream->expects($this->never())->method('read');
    $stream->expects($this->never())->method('close');
    $stream->expects($this->never())->method('detach');
    $stream->expects($this->never())->method('eof')->willReturn($eof);

    expect(fn () => (new Hasher())->hash($stream))
        ->toThrow(RuntimeException::class, 'Stream is not readable.');
})->with([false, true]);

it('preserves a readability-query failure without touching the borrowed cursor', function (): void {
    $failure = new RuntimeException('readability query failed');
    $stream = $this->createMock(StreamInterface::class);
    $stream->expects($this->once())->method('isReadable')->willThrowException($failure);
    $stream->expects($this->never())->method('rewind');
    $stream->expects($this->never())->method('eof');
    $stream->expects($this->never())->method('read');
    $stream->expects($this->never())->method('close');
    $observed = null;
    try {
        (new Hasher())->hash($stream);
    } catch (RuntimeException $error) {
        $observed = $error;
    }
    expect($observed)->toBe($failure);
});

it('preserves the original EOF-query failure after an empty read', function (): void {
    $cause = new RuntimeException('EOF query failed after empty read.');
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->once())->method('rewind');
    $stream->expects($this->once())->method('read')->with(8192)->willReturn('');
    $stream->expects($this->exactly(2))->method('eof')->willReturnCallback(
        static function () use ($cause): bool {
            static $calls = 0;
            if (++$calls === 2) {
                throw $cause;
            }
            return false;
        },
    );
    $stream->expects($this->never())->method('close');
    $stream->expects($this->never())->method('detach');
    $observed = null;
    try {
        (new Hasher())->hash($stream);
    } catch (RuntimeException $error) {
        $observed = $error;
    }
    expect($observed)->toBe($cause);
});

final class StringStream implements StreamInterface
{
    private int $position = 0;

    public function __construct(
        private readonly string $content,
    ) {}

    public function __toString(): string
    {
        return $this->content;
    }

    public function close(): void {}

    public function detach()
    {
        return null;
    }

    public function getSize(): ?int
    {
        return strlen($this->content);
    }

    public function tell(): int
    {
        return $this->position;
    }

    public function eof(): bool
    {
        return $this->position >= strlen($this->content);
    }

    public function isSeekable(): bool
    {
        return true;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        $target = match ($whence) {
            SEEK_SET => $offset,
            SEEK_CUR => $this->position + $offset,
            SEEK_END => strlen($this->content) + $offset,
            default => throw new RuntimeException('Invalid seek mode.'),
        };

        if ($target < 0) {
            throw new RuntimeException('Invalid seek position.');
        }

        $this->position = $target;
    }

    public function rewind(): void
    {
        $this->position = 0;
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new RuntimeException('Stream is not writable.');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function read(int $length): string
    {
        $chunk = substr($this->content, $this->position, $length);
        $this->position += strlen($chunk);

        return $chunk;
    }

    public function getContents(): string
    {
        $contents = substr($this->content, $this->position);
        $this->position = strlen($this->content);

        return $contents;
    }

    public function getMetadata(?string $key = null): mixed
    {
        return $key === null ? [] : null;
    }
}
