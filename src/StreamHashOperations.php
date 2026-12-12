<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Closure;
use HashContext;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

/** @internal Shared by Hasher and FileHasher. */
final class StreamHashOperations
{
    private function __construct() {}

    /**
     * Hashes checked blocks from an already prepared, caller-owned source.
     * The façade owns positioning, diagnostics and resource lifetime.
     *
     * @param positive-int $blockSize
     * @param resource|StreamInterface $stream
     * @param (Closure(string): Throwable)|null $invalidRead
     */
    public static function update(
        HashContext $context,
        int $blockSize,
        mixed $stream,
        ?Closure $invalidRead = null,
    ): void {
        while (!(is_object($stream) ? $stream->eof() : feof($stream))) {
            $chunk = is_object($stream) ? $stream->read($blockSize) : fread($stream, $blockSize);
            if ($chunk === false) {
                throw self::failure($invalidRead, 'Unable to read stream content.');
            }
            if (strlen($chunk) > $blockSize) {
                throw self::failure($invalidRead, 'Stream returned more bytes than requested.');
            }
            if ($chunk === '') {
                if (!(is_object($stream) ? $stream->eof() : feof($stream))) {
                    throw self::failure($invalidRead, 'Stream read made no progress before EOF.');
                }
                break;
            }
            hash_update($context, $chunk);
        }
    }

    /** @param (Closure(string): Throwable)|null $factory */
    private static function failure(?Closure $factory, string $message): Throwable
    {
        return $factory === null ? new RuntimeException($message) : $factory($message);
    }
}
