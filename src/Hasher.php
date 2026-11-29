<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Psr\Http\Message\StreamInterface;

final readonly class Hasher implements HasherInterface
{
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
            $chunk = $input->read(8192);
            if ($chunk === '') {
                if (!$input->eof()) {
                    throw new \RuntimeException('Stream read made no progress before EOF.');
                }
                break;
            }
            if (strlen($chunk) > 8192) {
                throw new \RuntimeException('Stream returned more bytes than requested.');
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
