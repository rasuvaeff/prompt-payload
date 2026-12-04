# rasuvaeff/prompt-payload

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/prompt-payload/v)](https://packagist.org/packages/rasuvaeff/prompt-payload)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/prompt-payload/downloads)](https://packagist.org/packages/rasuvaeff/prompt-payload)
[![Build](https://github.com/rasuvaeff/prompt-payload/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/prompt-payload/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/prompt-payload/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/prompt-payload/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/prompt-payload/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/prompt-payload/php)](https://packagist.org/packages/rasuvaeff/prompt-payload)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)

Компактная сериализация структурированных данных для LLM-промптов: TOON, CSV, Markdown-таблицы и compact JSON с автоматическим выбором формата, а также строгий декодер TOON v4.4, чтобы читать TOON обратно.

[English version](README.md)

> Работаете с AI-ассистентом? В [llms.txt](llms.txt) — компактный справочник по API, его можно передать модели.

## Требования

- PHP 8.3+
- `ext-json`
- Runtime-зависимостей нет: кодер и декодер TOON — собственные

## Установка

```bash
composer require rasuvaeff/prompt-payload
```

## Использование

Каждый кодер принимает PHP-значение в форме JSON и возвращает `EncodedPayload`:
блок, короткое пояснение формата для промпта и размер рядом с compact JSON того
же значения.

```php
use Rasuvaeff\PromptPayload\CsvEncoder;

$payload = (new CsvEncoder())->encode([
    ['author' => 'anna', 'text' => 'Great match!'],
    ['author' => 'oleg', 'text' => "Two lines:\nfirst and second"],
]);

$prompt = $payload->formatHint . "\n```csv\n" . $payload->text . "\n```";

$payload->bytes;                // байты блока, без пояснения
$payload->compactJsonBytes;     // байты того же значения в compact JSON
$payload->vsCompactJsonPercent; // отрицательный, если меньше compact JSON
```

### Выбор нотации

`AutoEncoder` кодирует значение во всех нотациях, которые могут его вместить, и
оставляет самую короткую. Он измеряет пояснение формата и блок вместе, так, как
они попадают в промпт (`hint . "\n" . block`), поэтому TOON не выигрывает на
маленьких данных за счёт неучтённого пояснения.

```php
use Rasuvaeff\PromptPayload\AutoEncoder;

$payload = (new AutoEncoder())->encode($rows);

$payload->notation; // Notation::Toon, ::Csv, ::MarkdownTable или ::CompactJson
$prompt = ($payload->formatHint === '' ? '' : $payload->formatHint . "\n") . $payload->text;
```

- Compact JSON и TOON принимают любое поддерживаемое значение, CSV и
  Markdown-таблица — только таблицу строк, поэтому валидное значение всегда
  получает результат и по выбранной метрике никогда не больше своего compact JSON.
- При равенстве: compact JSON, затем TOON, затем CSV, затем Markdown-таблица.
- CSV участвует в режиме «только строки»: `scalarsAsText` теряет типы и
  автоматически не выбирается никогда.
- Результат в точности тот, что вернул бы явный кодер этой нотации.
- По умолчанию размер в байтах; `new AutoEncoder(metric: $yourTokenCounter)`
  выбирает по токенам. В наших замерах порядок по байтам совпал с порядком по
  токенам, кроме tab против запятой, — поэтому разделитель по умолчанию запятая.
- `toonDelimiter:` и `toonIndent:` настраивают TOON-кандидата.
- Выбор стоит примерно в полтора раза дороже явного кодера, который в итоге
  выбран (каждый кандидат записывается один раз).

### Модель данных

| PHP-значение | JSON |
|---|---|
| `null`, `bool`, `int`, конечный `float`, `string` в UTF-8 | скаляр |
| массив с `array_is_list()`, включая `[]` | массив |
| `JsonObject`, `stdClass`, любой другой массив | объект; целочисленные ключи становятся строками |

`JsonObject` хранит строковые ключи в порядке добавления, включая `"0"` и `""`,
которые PHP-массив превращает в целочисленный ключ или список:

```php
use Rasuvaeff\PromptPayload\JsonObject;

JsonObject::fromPairs([['0', 'zero'], ['', 'empty']]); // {"0":"zero","":"empty"}
JsonObject::fromArray([]);                             // {}, а не []

$object->has('0');   // true
$object->get('0');   // 'zero'; OutOfBoundsException, если ключа нет
$object->toArray();  // обычный PHP-массив, рекурсивно; с потерями: {} становится [], "0" — целым ключом
```

Всё остальное (`NAN`/`INF`, невалидный UTF-8, ресурсы, замыкания, другие
объекты, циклы, вложенность глубже 512 уровней) бросает `InvalidPayload` —
`InvalidArgumentException`, у которого `path` указывает на значение, например
`$.rows[2].name`.

### Нотации

| Кодер | Нотация | Принимает | Пояснение формата |
|---|---|---|---|
| `ToonEncoder` | `Notation::Toon` | любое поддерживаемое значение | `$encoder->formatHint()`, называет разделитель |
| `CompactJsonEncoder` | `Notation::CompactJson` | любое поддерживаемое значение | нет |
| `CsvEncoder` | `Notation::Csv` | непустой список непустых объектов с одинаковыми колонками в одном порядке и только строковыми значениями | `CsvEncoder::FORMAT_HINT` |
| `new CsvEncoder(scalarsAsText: true)` | `Notation::Csv` | те же таблицы, также с ячейками-числами, булевыми и null | `CsvEncoder::SCALARS_AS_TEXT_HINT` |
| `MarkdownTableEncoder` | `Notation::MarkdownTable` | те же таблицы строк; без переводов строк, управляющих символов и пробелов по краям в ячейках и названиях колонок | `MarkdownTableEncoder::FORMAT_HINT` |

TOON следует [спеке v4.4](https://github.com/toon-format/spec/blob/v4.4.0/SPEC.md):
однородные массивы объектов становятся таблицами (`rows[2]{id,name}:` и по
строке на запись), поэтому сильнее всего он выигрывает на таблицах коротких
значений. На массивах объектов с вложенными объектами он бывает больше
compact JSON — доверьте выбор `AutoEncoder`.
`new ToonEncoder(delimiter: ToonDelimiter::Tab, indent: 4)` меняет разделитель
(по умолчанию запятая; ещё tab и pipe) и отступ (1–16). Целочисленные float
пишутся целыми, `-0.0` — как `0`, строки таблиц — в порядке заголовка. Пустой
объект — пустой документ (`''`, 0 байт, 0 строк).

Числа вне диапазона 1e-6 ≤ |n| < 1e21 пишутся в экспоненциальной форме (`1e-7`,
`1.5e+21`) с минимумом цифр, при котором значение восстанавливается. Кодер
собственный и пишет `{}`, ключи `"0"` и `""` точно; полный conformance-корпус
TOON v4.4.0 гоняется в тестах, все кейсы кодирования совпадают побайтно.

Compact JSON не экранирует Unicode и слеши (экранирование `json_encode` по
умолчанию обходится намного дороже в токенах на нелатинском тексте) и пишет
float в кратчайшей обратимой форме при любом `serialize_precision`.
Целочисленные float выходят целыми (`1.0` → `1`, `-0.0` → `-0`).

CSV следует RFC 4180: сначала заголовок, CRLF между записями, удвоенные
кавычки, пустые поля в кавычках, переводы строк внутри полей в кавычках
сохраняются. Ячейки — только строки, поэтому каждое значение читается ровно
так, как записано (режим по умолчанию); числа, `null` и вложенные значения
отклоняются, а не превращаются в текст. Управляющие символы, кроме CR и LF,
тоже отклоняются. `new CsvEncoder(scalarsAsText: true)` пишет числа, `true`,
`false` и `null` их текстом compact JSON (`42`, `1.5`, `null`) и меняет
пояснение формата: таблицы чисел короче, но типы ячеек при чтении теряются.
Вложенные значения по-прежнему отклоняются.

Markdown-таблица пишется компактно (`|a|b|`, строка-разделитель `|-|-|`, LF
между строками). Ячейки пишутся как есть, кроме `\` и `|`, перед которыми
ставится обратный слеш; ячейка, которую таблица не может сохранить как есть
(перевод строки, управляющий символ, пробел по краю), отклоняется. Остальная
Markdown-разметка в ячейке (`*`, `` ` ``, `<b>`) не экранируется: блок — данные
для модели, а не страница для рендера.

### Декодирование TOON

`ToonDecoder` читает TOON spec v4.4 обратно (все 404 кейса декодирования корпуса
v4.4.0 проходят точно, в строгом и нестрогом режиме). Объекты возвращаются как
`JsonObject`, массивы — как списки, поэтому `{}` и `[]`, `{"0": x}` и `[x]`
различаются.

```php
use Rasuvaeff\PromptPayload\InvalidToon;
use Rasuvaeff\PromptPayload\ToonDecoder;

$value = (new ToonDecoder())->decode("users[2]{id,name}:\n  1,Ann\n  2,Bob");

try {
    (new ToonDecoder())->decode("items[3]: a,b");
} catch (InvalidToon $e) {
    $e->toonLine; // 1
    $e->reason;   // 'header declares 3, found 2'
}

(new ToonDecoder())->validate($text); // list<InvalidToon>: пробелы в конце строк, затем первая ошибка декодирования
new ToonDecoder(strict: false, indent: 4);
```

- Строгий режим (по умолчанию) — ошибка на каждое условие §14 спеки:
  несовпадение счётчиков и ширины строк, повторные ключи, неверные отступы,
  пустые строки внутри таблицы, битые заголовки и escape-последовательности,
  лишнее содержимое в конце. `strict: false` применяет ровно пять
  восстановлений из §14.4.
- Числа: токен без дробной части и экспоненты, помещающийся в PHP `int`,
  становится `int`, любое другое число — `float` (целое больше `PHP_INT_MAX` —
  приближённым `float`); `-0` — это `0`. Число за пределами диапазона float
  (`1e400`) — ошибка, а не `INF`.
- Вложенность глубже 512 уровней — ошибка; лимит тот же, что у кодеров, поэтому
  всё, что декодировалось, можно закодировать обратно.
- Чтение линейно по размеру документа; декодированное значение занимает
  примерно 0,7 КБ на строку таблицы из двух ячеек.
- На входе байты: невалидный UTF-8 — ошибка, без подмены символов.
- `validate()` сообщает то, что должен валидатор (§13.3): каждую строку с
  пробелами в конце, затем первую ошибку декодирования; пустой список — документ
  валиден.

### Размер

`SizeMetric` измеряет текст промпта; `ByteSizeMetric` (`strlen`) — метрика по
умолчанию для `AutoEncoder`. Свой токенизатор подключается
реализацией `measure(string $text): int`; пакет токенизатор не поставляет.

`EncodedPayload::$lines` считает физические строки: CRLF — один перевод
строки, завершающий перевод строки не добавляет строку, у пустого блока 0 строк.

### Публичный API

| Тип | Описание |
|---|---|
| `PayloadEncoder` | `encode(mixed $payload): EncodedPayload` |
| `AutoEncoder` | самая короткая из TOON, CSV, Markdown-таблицы и compact JSON по `SizeMetric` |
| `CompactJsonEncoder` | compact JSON, база для всех сравнений |
| `CsvEncoder` | CSV по RFC 4180 для таблиц строк; опция `scalarsAsText` |
| `MarkdownTableEncoder` | Markdown-таблица (GitHub-flavored) для таблиц строк |
| `ToonEncoder` | TOON spec v4.4; `formatHint()` |
| `ToonDecoder` | декодер TOON spec v4.4: `decode()`, `validate()`; строгий или нет |
| `InvalidToon` | `toonLine` и `reason` документа, который не декодируется |
| `ToonDelimiter` | `Comma`, `Tab`, `Pipe` |
| `EncodedPayload` | `text`, `notation`, `formatHint`, `bytes`, `lines`, `compactJsonBytes`, `vsCompactJsonPercent` |
| `Notation` | `Toon`, `Csv`, `CompactJson`, `MarkdownTable` |
| `JsonObject` | упорядоченный объект со строковыми ключами: `fromPairs()`, `fromArray()`, `has()`, `get()`, `keys()`, `pairs()`, `toArray()`, итерируемый, countable |
| `SizeMetric` / `ByteSizeMetric` | размер текста промпта |
| `InvalidPayload` | `path` и `reason` отклонённого значения |

## Замеры

Токены для синтетических датасетов из `tools/token-table/datasets/`, полный
промпт (одинаковая задача + пояснение формата + блок в code fence), tiktoken
0.14.0 `o200k_base`, против того же промпта с compact JSON. **Жирным** — что
выбирает `AutoEncoder` по байтам. Полная таблица, включая `cl100k_base`:
[tools/token-table/RESULTS.md](tools/token-table/RESULTS.md); `make token-table`
пересчитывает её.

| Датасет | Форма | `json_encode` по умолчанию | TOON | CSV | Markdown |
|---|---|---|---|---|---|
| `player_stats` | 48 строк чисел | +0.0% | **−37.5%** | — | — |
| `match_report` | объект с двумя таблицами | +0.0% | **−29.3%** | — | — |
| `english_messages` | 100 строк английского текста | +0.0% | −16.4% | **−25.4%** | −17.6% |
| `messages` | 200 строк кириллицы | +465.7% | −10.8% | **−14.3%** | −11.0% |
| `short_table` | 5 строк строк | +146.8% | +38.5% | **−7.3%** | +5.5% |
| `tool_feed` | 20 элементов с вложенными объектами | +331.3% | +16.8% | — (**JSON**) | — |
| `articles` | 10 длинных многострочных текстов | +673.7% | +5.1% | — (**JSON**) | — |

На этих датасетах `AutoEncoder` ни разу не дал промпт с большим числом токенов,
чем compact JSON. Markdown-таблица здесь не выиграла ни разу: на текстовых
таблицах она короче compact JSON и TOON, но не CSV; выигрывает она, когда ячейки
полны кавычек и запятых, которые CSV приходится экранировать. Самая большая экономия на нелатинском тексте — от отказа
экранировать Unicode. TOON проигрывает на вложенном ответе инструмента, поэтому
выбор под каждое значение и нужен. Это только число токенов: качество ответов
модели на разных нотациях не измерялось.

CPU (`composer bench`, 500 строк × 6 строковых колонок, PHP 8.5): `json_encode`
0,5 мс, `CompactJsonEncoder` 2,4 мс, `CsvEncoder` 3,5 мс, `MarkdownTableEncoder`
3,5 мс, `ToonEncoder` 4,3 мс, `AutoEncoder` 5,3 мс (выбирает CSV); `ToonDecoder` на
той же таблице 2,4 мс против 1,1 мс у `json_decode`. Валидация, модель объекта с
упорядоченными ключами и база compact JSON стоят примерно ×5 к голому
`json_encode`.

## Безопасность

- Кодеры только сериализуют, ничего не вычисляют и не загружают.
- Результат идёт в промпт. Текст внутри данных для кодера остаётся данными, но
  модель может выполнить написанные в нём инструкции: пользовательские значения
  в промпте недоверенные при любой нотации.
- CSV рассчитан на модель, а не на табличный редактор: ячейки, начинающиеся с
  `=`, `+`, `-` или `@`, не обезвреживаются от формульных инъекций.

## Примеры

Исполняемые скрипты — в [examples/](examples/).
Примеры должны выполняться без фатальных ошибок и соответствовать
документированному публичному API.

| Скрипт | Что показывает | Нужен сервер? |
|---|---|---|
| `encode.php` | TOON, compact JSON, CSV и Markdown одной таблицы, выбор `AutoEncoder`, промпт из `formatHint` + `text`, отклонённая CSV-ячейка, CSV со `scalarsAsText` | нет |
| `decode.php` | чтение TOON через `ToonDecoder`, `validate()` и строка из `InvalidToon` | нет |
| `prompt.php` | полный шаблон промпта с данными от `AutoEncoder` | нет |

## Разработка

PHP/Composer на хосте нет — всё через Docker-образ `composer:2`:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer bench
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

`make token-table` пересчитывает `tools/token-table/RESULTS.md` (нужна сеть для
pip и словарей tiktoken).

Или через Make:

```bash
make install
make build
make cs-fix
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` и `make mutation` ставят `pcov` внутри контейнера
`composer:2`: в базовом образе нет драйвера покрытия.

Корпус conformance-тестов TOON (toon-format/spec v4.4.0, MIT) лежит в
`tests/ToonConformance/corpus/` вместе с лицензией; `bin/import-toon-fixtures`
импортирует его заново. `tests/` не входит в дистрибутив пакета.
`ToonConformanceTest` сравнивает кодирование побайтно, а декодирование — точно,
в JSON-модели, где `{}` и `[]` различаются.

## Лицензия

[BSD-3-Clause](LICENSE.md)
