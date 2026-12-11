<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Closure;
use HashContext;
use Throwable;

/** @internal Shared by Hasher and FileHasher. */
final class StreamHashOperations
{
    private function __construct() {}

    /**
     * Hashes each checked block from a source already prepared by the caller.
     *
     * @param positive-int $blockSize
     * @param Closure(positive-int): string $read
     * @param Closure(): bool $eof
     * @param Closure(string): Throwable $invalidRead
     */
    public static function update(
        HashContext $context,
        int $blockSize,
        Closure $read,
        Closure $eof,
        Closure $invalidRead,
    ): void {
        while (!$eof()) {
            $chunk = $read($blockSize);
            if (strlen($chunk) > $blockSize) {
                throw $invalidRead('Stream returned more bytes than requested.');
            }
            if ($chunk === '') {
                if (!$eof()) {
                    throw $invalidRead('Stream read made no progress before EOF.');
                }
                break;
            }
            hash_update($context, $chunk);
        }
    }
}
