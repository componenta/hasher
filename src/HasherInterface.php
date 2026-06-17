<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Psr\Http\Message\StreamInterface;

interface HasherInterface
{
    public function hash(string|StreamInterface $input): string;
}
