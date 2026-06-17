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
