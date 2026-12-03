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

        $input->rewind();
        $context = hash_init($this->algorithm);

        while (!$input->eof()) {
            $chunk = $input->read(self::READ_BYTES);
            if (strlen($chunk) > self::READ_BYTES) {
                throw new \RuntimeException('Stream returned more bytes than requested.');
            }
            if ($chunk === '') {
                if (!$input->eof()) {
                    throw new \RuntimeException('Stream read made no progress before EOF.');
                }
                break;
            }
            hash_update($context, $chunk);
        }

        $hash = hash_final($context);
        $input->rewind();

        return $hash;
    }

    public function withAlgorithm(string $algorithm): self
    {
        return new self($algorithm);
    }
}
