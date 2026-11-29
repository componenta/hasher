# Componenta Hasher

Контракт и стандартная реализация для хэширования строк и PSR-7 stream.

Пакет нужен, когда сервисы должны хэшировать либо строку в памяти, либо поток через одну небольшую абстракцию.

## Установка

```bash
composer require componenta/hasher
```

## Использование

```php
use Componenta\Stdlib\Hasher;

$hasher = new Hasher('sha256');

$hash = $hasher->hash('content');
$sha1 = $hasher->withAlgorithm('sha1');
```

`Hasher` открывает выбранный алгоритм для чтения:

```php
$hasher->algorithm; // sha256
```

`withAlgorithm()` возвращает новый immutable-экземпляр.

## Контракт

```php
use Psr\Http\Message\StreamInterface;

interface HasherInterface
{
    public function hash(string|StreamInterface $input): string;
}
```

Если передан stream, стандартная реализация перематывает его перед хэшированием и ещё раз после хэширования. После расчёта digest вызывающий код может передать тот же stream в storage.

Неполное чтение допустимо. Пустое чтение до конца потока или получение большего числа байтов, чем запрошено, вызывает `RuntimeException`; частичный результат не возвращается. Повторная перемотка гарантируется только при успешном хэшировании. Поток должен поддерживать перемотку.

## Связанные пакеты

| Пакет | Зачем нужен здесь |
|---|---|
| `componenta/file-hasher` | Хэширует файлы по имени файла. |
| `componenta/password` | Хэширует пароли через специальный password API PHP. |
