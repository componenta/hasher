<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Componenta\Stdlib\Internal\StreamReadResult;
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
            $chunk = StreamReadResult::validate($input, $input->read(self::READ_BYTES), self::READ_BYTES);
            if ($chunk === null) {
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
