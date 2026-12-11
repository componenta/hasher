<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Psr\Http\Message\StreamInterface;

final readonly class Hasher implements HasherInterface
{
    private const int READ_BYTES = 8192;

    public function __construct(
        private(set) string $algorithm = 'sha256',
    ) {}

    #[\Override]
    public function hash(string|StreamInterface $input): string
    {
        if (is_string($input)) {
            return hash($this->algorithm, $input);
        }

        // EOF alone does not establish that an input is readable (for example
        // an empty write-only or detached stream can already report EOF).
        if (!$input->isReadable()) {
            throw new \RuntimeException('Stream is not readable.');
        }

        $input->rewind();
        $context = hash_init($this->algorithm);

        StreamHashOperations::update(
            $context,
            self::READ_BYTES,
            $input->read(...),
            $input->eof(...),
            static fn (string $message): \RuntimeException => new \RuntimeException($message),
        );

        $hash = hash_final($context);
        $input->rewind();

        return $hash;
    }

    public function withAlgorithm(string $algorithm): self
    {
        return new self($algorithm);
    }
}
