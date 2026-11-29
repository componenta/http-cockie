# Componenta HTTP Cookie

Независимая библиотека HTTP-cookie для 64-разрядного PHP 8.4+. Не зависит от PSR-7, не обращается к суперглобальным переменным и не отправляет заголовки самостоятельно.

## Публичный API

| Тип | Назначение |
|---|---|
| `CookieDefinition` | Неизменяемые имя, область действия и атрибуты cookie. По умолчанию: только текущий хост, Path=/, Secure, HttpOnly, SameSite=Lax. |
| `Cookie` | Неизменяемое значение исходящего заголовка Set-Cookie. Метод `toHeader(): string`. |
| `CookiePair` | Имя и исходное значение из заголовка. Метод `fromValue()` кодирует логическое значение; `decodedValue()` явно декодирует проценты, не заменяя плюс пробелом. |
| `CookieHeader` | Строгий разбор и сборка входящего Cookie; сохраняет порядок и повторяющиеся имена. |
| `SetCookieHeaders` | Замена только cookie с совпадающими именем, доменом, путём и признаком Partitioned. |
| `SameSite` | Strict, Lax и None; метод `fromString()` не зависит от регистра. |

`CookieDefinition::create(string $value, ?int $expiresAt = null, ?int $maxAge = null): Cookie` кодирует логическое значение через rawurlencode(). `createRaw()` принимает корректное значение заголовка без перекодирования. `createForLifetime(string $value, int $lifetime, int $now): Cookie` принимает положительный срок и явную временную метку Unix. `expire(): Cookie` удаляет cookie с той же областью действия. Поддерживаемые годы срока действия — 1601–9999; Max-Age=0 означает немедленное истечение.

`CookieHeader::parse(string $header): array` возвращает список пар. `unique(string $header, string $name): ?CookiePair` отклоняет неоднозначность при повторении имени. Некорректный синтаксис вызывает InvalidArgumentException.

`SetCookieHeaders::replace(array $headers, Cookie $cookie): array` работает с отдельными значениями заголовков, не объединяя их запятой. Неизвестные, неоднозначные и посторонние заголовки сохраняются. Неявные домен и путь не вычисляются: библиотека не реализует хранилище cookie браузера, не проверяет публичные суффиксы и не определяет происхождение запроса. Политика авторизации, сессий, CSRF и фактическая отправка остаются у потребителя.

Установка: `composer require componenta/http-cookie`. Проверки: `composer check`.
