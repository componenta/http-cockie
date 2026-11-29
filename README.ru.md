# Componenta HTTP Cookie

Независимая библиотека HTTP-cookie для 64-разрядного PHP 8.4+. Ядро не использует PSR-7, не обращается к суперглобальным переменным и не отправляет заголовки самостоятельно. Встроенные адаптеры зависят только от контрактов `psr/http-message` (1.x или 2.x), без конкретной реализации.

## Публичный API

| Тип | Назначение |
|---|---|
| `CookieDefinition` | Неизменяемые имя, область действия и атрибуты cookie. По умолчанию: только текущий хост, Path=/, Secure, HttpOnly, SameSite=Lax. |
| `Cookie` | Неизменяемое значение исходящего заголовка Set-Cookie. Метод `toHeader(): string`. |
| `CookiePair` | Имя и исходное значение из заголовка. Метод `fromValue()` кодирует логическое значение; `decodedValue()` явно декодирует проценты, не заменяя плюс пробелом. |
| `CookieHeader` | Строгий разбор и сборка входящего Cookie; сохраняет порядок и повторяющиеся имена. |
| `CookieHeaderLimits` | Настраиваемые ограничения числа полей, пар и суммарного размера. |
| `SetCookieHeaders` | Поиск, удаление и замена явной области действия; строгая замена исключительного имени. |
| `SameSite` | Strict, Lax и None; метод `fromString()` не зависит от регистра. |

`CookieDefinition::create(string $value, ?int $expiresAt = null, ?int $maxAge = null): Cookie` кодирует логическое значение через rawurlencode(). `createRaw()` принимает корректное значение заголовка без перекодирования. `createForLifetime(string $value, int $lifetime, int $now): Cookie` принимает положительный срок и явную временную метку Unix. `expire(): Cookie` удаляет cookie с той же областью действия. Поддерживаемые годы срока действия — 1601–9999; Max-Age=0 означает немедленное истечение.

`CookieHeader::parse(string $header): array` возвращает список пар. `unique(string $header, string $name): ?CookiePair` и `uniqueFromHeaders(iterable $headers, string $name): ?CookiePair` отклоняют повторение имени, в том числе в разных полях Cookie. Передавайте отдельные значения, не объединяя их запятой. Некорректный синтаксис вызывает InvalidArgumentException.

`CookieHeader::readValue(array $headers, array $parameters, string $name): ?string` при наличии исходных полей использует именно их, отклоняет ошибки и повторы и декодирует найденное значение один раз. Только при отсутствии полей используется уже разобранный массив без повторного декодирования. Адаптеры, которые намеренно переопределяют параметры, могут выбрать другую политику.

`SetCookieHeaders::replace(array $headers, Cookie $cookie): array` работает с отдельными значениями заголовков, не объединяя их запятой. Неизвестные, неоднозначные и посторонние заголовки сохраняются, если они безопасны как значения поля HTTP; управляющие символы отклоняются. Сохранение других областей действия намеренно; формирование ответа без одноимённых cookie остаётся обязанностью потребителя (RFC 6265, §4.1.1). Неявные домен и путь не вычисляются: библиотека не реализует хранилище cookie браузера, не проверяет публичные суффиксы и не определяет происхождение запроса. Политика авторизации, сессий, CSRF и фактическая отправка остаются у потребителя.

Установка: `composer require componenta/http-cookie`. Проверки: `composer check`.

## Конфигурация из массива

`CookieDefinition::fromArray(array $params): CookieDefinition` принимает обязательное строковое имя `name`, необязательные `path`, `domain`, `secure`, `httpOnly`, `sameSite` (перечисление, строка без учёта регистра или null) и `partitioned`. Неизвестные ключи и неправильные типы отклоняются. Явный null для пути, домена и SameSite сохраняется. Домен не берётся из запроса. `toArray(): array` возвращает нормализованную конфигурацию со строковым значением SameSite.

## Операции над заголовками

`CookieHeader::parseFromHeaders(iterable $headers, ?CookieHeaderLimits $limits = null): array` сохраняет все пары в исходном порядке. `replace(iterable $pairs, CookiePair $pair): array` заменяет все вхождения указанного имени, добавляя новую пару в конец. `remove(iterable $pairs, string $name): array` удаляет только указанное имя. Посторонние повторения сохраняются.

Методы чтения и разбора принимают необязательный объект `CookieHeaderLimits`: 16 384 байта суммарно по значениям полей, 256 пар, 32 поля при настройках по умолчанию. null означает отсутствие ограничений библиотеки; ограничения HTTP-сервера остаются обязательными. Эти лимиты относятся к исходным полям, а не к уже разобранному массиву.

`SetCookieHeaders::matching(array $headers, CookieDefinition $definition): array` возвращает исходные поля с совпавшей явной областью действия. `remove(array $headers, CookieDefinition $definition): array` удаляет подготовленные поля, но не удаляет cookie в браузере. Для удаления в браузере используйте `expire()`. `replaceExclusive(array $headers, Cookie $cookie): array` отклоняет неразличимые поля и конфликты областей действия одноимённых cookie; посторонние однозначно разобранные поля сохраняются. Режим предназначен для учётных данных.

PSR-7: передавайте отдельные поля через `getHeader()`, не через `getHeaderLine()`. `getCookieParams()` — отдельное разобранное представление; оно не синхронизируется автоматически с заголовком. Сокрытие значений в отладочном выводе не защищает их при произвольной сериализации, JSON-кодировании, рефлексии или прямом журналировании.

## Интеграция с PSR-7

В том же пакете находятся `Componenta\Http\Cookie\Psr7\RequestCookies` и `ResponseCookies`. Оба класса не хранят состояние и работают с неизменяемыми сообщениями PSR-7.

### RequestCookies

| Метод | Назначение |
|---|---|
| `all(RequestInterface $request, ?CookieHeaderLimits $limits = null): array` | Все пары из исходных полей, включая повторения, в исходном порядке. |
| `get(RequestInterface $request, string $name, ?CookieHeaderLimits $limits = null): ?CookiePair` | Единственная пара из заголовка; некорректный синтаксис и повтор имени отклоняются. |
| `readValue(ServerRequestInterface $request, string $name, ?CookieHeaderLimits $limits = null): ?string` | Декодирует исходное значение один раз. Только при отсутствии исходных полей читает уже разобранный строковый параметр без декодирования. |
| `set(RequestInterface $request, CookiePair $pair, ?CookieHeaderLimits $limits = null): RequestInterface` | Заменяет все пары данного имени одной парой, сохраняя посторонние повторения. |
| `remove(RequestInterface $request, string $name, ?CookieHeaderLimits $limits = null): RequestInterface` | Удаляет пары данного имени; если удалена последняя пара, удаляет поле. |

Исходный запрос не изменяется. При изменении пары собираются в одно поле Cookie. Ограничения действуют на входные данные и результирующее поле.

**Два независимых представления:** `all()`, `get()`, `set()` и `remove()` работают только с исходными полями и не меняют `getCookieParams()`. После удаления последнего поля отдельно заданные параметры снова могут использоваться явным резервным чтением `readValue()`. При необходимости изменить также разобранные параметры используйте `withCookieParams()` явно. Для чтения исключительно исходных полей используйте `get()?->decodedValue()`. Некорректное или повторяющееся исходное значение никогда не заменяется резервным параметром.

### ResponseCookies

| Метод | Назначение |
|---|---|
| `all(ResponseInterface $response): array` | Все исходные отдельные поля Set-Cookie. |
| `matching(ResponseInterface $response, CookieDefinition $definition): array` | Все поля с совпадающими явными именем, доменом, путём и признаком Partitioned. |
| `get(ResponseInterface $response, CookieDefinition $definition): ?string` | Единственное исходное поле или null; повтор области действия вызывает исключение. |
| `set(ResponseInterface $response, Cookie $cookie): ResponseInterface` | Заменяет только совпадающую область действия. |
| `setExclusive(ResponseInterface $response, Cookie $cookie): ResponseInterface` | Отклоняет неоднозначные поля и конфликты областей действия одноимённых cookie. Рекомендуется для учётных данных. |
| `expire(ResponseInterface $response, CookieDefinition $definition): ResponseInterface` | Отправляет cookie с истекшим сроком для исходной области действия. Для исключительного имени используйте `setExclusive($response, $definition->expire())`. |
| `remove(ResponseInterface $response, CookieDefinition $definition): ResponseInterface` | Удаляет подготовленные поля ответа, а не cookie из браузера. |

Поиск и чтение используют определение явной области действия из ядра, а не полный браузерный разбор Set-Cookie. Сохранение исходных строк исключает потерю неизвестных атрибутов. Посторонние поля, тело и статус ответа не изменяются. Поля Set-Cookie никогда не объединяются запятой.
