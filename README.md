# Componenta Hasher

Stream-aware content hashing contract and default implementation.

Use this package when services need to hash either an in-memory string or a PSR-7 stream through one small abstraction.

## Installation

```bash
composer require componenta/hasher
```

## Usage

```php
use Componenta\Stdlib\Hasher;

$hasher = new Hasher('sha256');

$hash = $hasher->hash('content');
$sha1 = $hasher->withAlgorithm('sha1');
```

`Hasher` exposes the selected algorithm as read-only public state:

```php
$hasher->algorithm; // sha256
```

`withAlgorithm()` returns a new immutable instance.

## Contract

```php
use Psr\Http\Message\StreamInterface;

interface HasherInterface
{
    public function hash(string|StreamInterface $input): string;
}
```

The default implementation borrows the stream, checks `isReadable()` and rewinds it before reading. An unreadable stream is rejected before moving its cursor, even when it reports EOF. A successful call leaves the same open stream at byte zero, ready for the caller to pass to storage.

Short reads are accepted. An empty read before EOF or a read returning more bytes than requested throws `RuntimeException`. A stream must support rewinding. Exceptions from `isReadable()`, `read()`, `eof()`, and either rewind propagate unchanged. After a failure, the position reflects the operations the stream completed. Unsupported algorithms raise PHP's `ValueError` during hashing.

## Related Packages

| Package | Why it matters here |
|---|---|
| `componenta/file-hasher` | Hashes files by filename. |
| `componenta/password` | Hashes passwords with PHP's dedicated password API. |
