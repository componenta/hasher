<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\Hasher;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

it('hashes strings', function (): void {
    $hasher = new Hasher();

    expect($hasher->hash('content'))->toBe(hash('sha256', 'content'));
});

it('hashes streams and rewinds them after hashing', function (): void {
    $stream = new StringStream('content');
    $stream->read(3);

    $hasher = new Hasher();

    expect($hasher->hash($stream))->toBe(hash('sha256', 'content'))
        ->and($stream->tell())->toBe(0);
});

it('exposes algorithm and returns changed copies', function (): void {
    $hasher = new Hasher('sha256');
    $sha1 = $hasher->withAlgorithm('sha1');

    expect($hasher->algorithm)->toBe('sha256')
        ->and($sha1)->not->toBe($hasher)
        ->and($sha1->algorithm)->toBe('sha1')
        ->and($sha1->hash('content'))->toBe(hash('sha1', 'content'));
});

it('rejects an empty read before EOF without retrying or returning a partial digest', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->expects($this->once())->method('rewind');
    $stream->expects($this->exactly(2))->method('read')->with(8192)
        ->willReturnOnConsecutiveCalls('prefix', '');
    $stream->method('eof')->willReturn(false);

    expect(fn () => (new Hasher())->hash($stream))
        ->toThrow(RuntimeException::class, 'Stream read made no progress before EOF.');
});

it('hashes short binary reads and accepts an empty read that establishes EOF', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->expects($this->exactly(2))->method('rewind');
    $stream->expects($this->exactly(3))->method('read')->with(8192)
        ->willReturnOnConsecutiveCalls("a\0", "\xffb", '');
    $stream->method('eof')->willReturnOnConsecutiveCalls(false, false, false, true);

    expect((new Hasher())->hash($stream))->toBe(hash('sha256', "a\0\xffb"));
});

it('rejects reads larger than requested', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->expects($this->once())->method('rewind');
    $stream->method('eof')->willReturn(false);
    $stream->expects($this->once())->method('read')->with(8192)
        ->willReturn(str_repeat('a', 8193));

    expect(fn () => (new Hasher())->hash($stream))
        ->toThrow(RuntimeException::class, 'Stream returned more bytes than requested.');
});

it('hashes empty streams and rewinds them on success', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->expects($this->exactly(2))->method('rewind');
    $stream->expects($this->never())->method('read');
    $stream->method('eof')->willReturn(true);

    expect((new Hasher())->hash($stream))->toBe(hash('sha256', ''));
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
