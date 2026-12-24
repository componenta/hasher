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
$hex = $hash->hex;
$bytes = $hash->bytes;
$sha1 = $hasher->withAlgorithm('sha1');
```

The read-only property keeps the spelling supplied to the constructor.

```php
$hasher->algorithm; // sha256
```

`withAlgorithm()` returns a new immutable instance.

Both strings and PSR-7 streams produce a `Componenta\Stdlib\Hash`. It stores the lowercase algorithm name and the digest bytes. Read `hex`, `base64` or `base64Url` for text. Casting to `string` returns `hex`. Compare two values with `$hash->equals($other)` to check both the algorithm and the bytes. JSON contains `algorithm` and `hex`.

## Computing and restoring a hash

`Hash::compute($data, 'sha256')` hashes a string and defaults to SHA-256. To restore an existing digest, provide its algorithm and one of the representations below. The properties `length` and `bits` describe the digest size in bytes and bits.

| Input | Call |
|---|---|
| Raw digest bytes | `new Hash($algorithm, $bytes)` |
| Uppercase, lowercase or mixed hexadecimal digits | `Hash::fromHex($algorithm, $hex)` |
| Standard Base64 with required padding | `Hash::fromBase64($algorithm, $value)` |
| Base64URL without padding | `Hash::fromBase64Url($algorithm, $value)` |
| Decoded JSON object with exactly two string fields | `Hash::fromArray(['algorithm' => $algorithm, 'hex' => $hex])` |

Restoring a digest rejects unknown algorithms, incorrect byte counts and invalid encodings with `InvalidArgumentException`. Both Base64 formats must be canonical, without whitespace. Native PHP serialization uses the same fields as JSON.

## Contract

```php
use Componenta\Stdlib\Hash;
use Psr\Http\Message\StreamInterface;

interface HasherInterface
{
    public function hash(string|StreamInterface $input): Hash;
}
```

The default implementation borrows the stream, checks `isReadable()` and rewinds it before reading. An unreadable stream is rejected before moving its cursor, even when it reports EOF. A successful call leaves the same open stream at byte zero, ready for the caller to pass to storage.

Short reads are accepted. An empty read before EOF or a read returning more bytes than requested throws `RuntimeException`. A stream must support rewinding. Exceptions from `isReadable()`, `read()`, `eof()`, and either rewind propagate unchanged. After a failure, the position reflects the operations the stream completed. Unsupported algorithms raise PHP's `ValueError` during hashing.

## Related Packages

| Package | Why it matters here |
|---|---|
| `componenta/file-hasher` | Hashes files by filename. |
| `componenta/password` | Hashes passwords with PHP's dedicated password API. |
