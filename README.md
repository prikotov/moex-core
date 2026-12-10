# MOEX Core

Клиент MOEX ISS API (Московская Биржа): библиотека сервисов для PHP-приложений и CLI утилита `moex`.
Один клиент на оба способа — CLI вызывает те же сервисы.

## Установка

```bash
composer require prikotov/moex-core:@dev
```

PHP 8.4+. Базовый URL задаётся переменной `MOEX_BASE_URL` (по умолчанию `https://iss.moex.com/iss`).

## CLI

```bash
./vendor/bin/moex security:search "Сбербанк" --type common_share --traded-only
./vendor/bin/moex security:specification SBER
./vendor/bin/moex security:trade-data SBER
./vendor/bin/moex security:trade-data RU000A10BK17 --market bonds --board TQCB
./vendor/bin/moex security:aggregates SBER
./vendor/bin/moex security:indices SBER
./vendor/bin/moex security:candles SBER --from=2026-01-01 --interval=24 --max-pages=8 --main-only
./vendor/bin/moex schedule:days --from=2026-12-01 --till=2026-12-31
```

| Команда | Описание |
|---------|----------|
| `security:search <запрос> [--type] [--traded-only] [--limit]` | Поиск инструмента; результат ранжирован: точный SECID, префикс SECID, вхождение в имя |
| `security:specification <тикер>` | Спецификация инструмента (ISIN, List Level, Type) |
| `security:trade-data <тикер> [--engine] [--market] [--board]` | Текущие рыночные данные (Last, Open/High/Low, Volume) |
| `security:aggregates <тикер> [--date=YYYY-MM-DD]` | Агрегированные итоги торгов |
| `security:indices <тикер> [--all]` | Индексы МосБиржи, в которые входит бумага; `--all` — с исключёнными |
| `security:candles <тикер> [options]` | Исторические свечи (OHLCV) |
| `schedule [options]` | Время торговых сессий режима |
| `schedule:days [--engine] [--from] [--till]` | Торговый календарь режима на диапазон дат |

Все команды поддерживают `--format`: `md` (по умолчанию), `json`, `csv`, `text`.

### Свечи

```bash
moex security:candles SBER --from=2026-01-01 --to=2026-06-30 --interval=24 --max-pages=8 --main-only
```

| Опция | Описание | По умолчанию |
|-------|----------|--------------|
| --from, -f | Начало периода. Без него ISS отдаёт самые старые свечи | нет |
| --to, -t | Конец периода | нет |
| --interval, -i | Интервал: 1, 10, 60 минут, 24 (день), 7, 31 (месяц), 4 | 60 |
| --limit, -l | Макс. свечей в выводе (последние) | 100 |
| --engine, --market, --board | Режим, рынок и площадка | stock, shares, TQBR |
| --max-pages | Страниц истории по 500 свечей | 1 |
| --main-only | Убрать строки выходных и праздничных вечерних сессий | выкл |

## Библиотека

Сервисы возвращают объекты-результаты (`success`, `error`, данные) и не бросают исключений:
ошибка сети превращается в `success: false` с текстом. Каждый результат несёт `request` — путь
и параметры запроса к ISS — для ссылки на источник. Исключение — «сырые» сервисы
(`IndexAnalyticsService`, `EngineDescriptionService`, `IndexHistoryService`): они возвращают блоки ISS
как есть, без кастов, и при ошибке сети, невалидном JSON или отсутствии блока бросают `InfrastructureException`.
`SecurityService::getBoardSecuritiesRaw` тоже отдаёт сырые строки — блоки `securities`, `marketdata`,
`marketdata_yields` и `dataversion` ответа «инструмент на режиме торгов» без `iss.only` и `*.columns`, — но,
как остальные методы `SecurityService`, не бросает: ошибка сети, невалидный JSON, отсутствие или битость
`securities`/`marketdata` дают `success: false`; отсутствие `marketdata_yields` или `dataversion` — не ошибка
(`marketdataYieldsPresent: false`, список пуст).

```php
use Moex\Core\Component\Moex\MoexIssComponent;
use Moex\Core\Component\Moex\IssUrl;
use Moex\Core\Service\Candle\CandleService;
use Moex\Core\Service\Index\IndexHistoryService;
use Moex\Core\Service\Security\SecurityService;
use Psr\Log\NullLogger;

$component = new MoexIssComponent(new NullLogger(), IssUrl::DEFAULT_BASE_URL);

$security = new SecurityService($component);
$result = $security->getSpecification('SBER');          // success, error, request
$spec = $result->specifications[0];
$primary = $spec->primaryBoard?->boardId;               // TQBR
$spec->boardsInIssOrder;  // площадки в порядке ISS (secId, boardGroupId, marketId, engineId); boards — те же объекты,
                           // отсортированы по (is_primary, is_traded)
$url = IssUrl::build(IssUrl::DEFAULT_BASE_URL, $result->request['path'] ?? '', [], $result->request['query'] ?? []);

$found = $security->searchRanked('LSRG', 'common_share', tradedOnly: true)->securities;
$indices = $security->getIndices('LSRG', onlyActual: false);   // isActive, asOf

$board = $security->getBoardSecuritiesRaw('SBER', 'stock', 'shares', 'TQBR');   // без iss.only и *.columns
$board->securities;              // list<BoardSecuritiesRawDto>: fields — карта имя → значение без кастов, secid, boardid
$board->marketdata;
$board->marketdataYieldsPresent; // false — блока marketdata_yields нет в ответе (не то же, что «пустой»)

$candles = new CandleService($component);
$history = $candles->getCandles('SBER', '2026-01-01', '2026-06-30', '24', maxPages: 8, mainSessionOnly: true);
$history->pages;        // сколько запросов к ISS
$history->truncated;    // история оборвана по maxPages

$indexHistory = new IndexHistoryService($component);
$dates = $indexHistory->getIndexHistoryDates('IMOEX', 'SNDX')->dates;           // from, till истории индекса
$page = $indexHistory->getIndexHistoryPage('IMOEX', 'SNDX', '2026-12-01', 0);    // до 100 строк + history.cursor
$page->history;        // сырые строки без кастов: TRADEDATE, CLOSE, OPEN, HIGH, LOW, VALUE, ...
$page->cursor;         // INDEX, TOTAL, PAGESIZE — следующая страница: start = INDEX + PAGESIZE
```

| Сервис | Методы |
|--------|---------|
| `SecurityService` | `search`, `searchRanked`, `getSpecification`, `getTradeData`, `getBoardSecuritiesRaw`, `getAggregates`, `getIndices` |
| `CandleService` | `getCandles` |
| `ScheduleService` | `getTradingSchedule`, `getWorkingDays` |
| `IndexAnalyticsService` | `getIndexAnalyticsList`, `getIndexAnalyticsComposition` |
| `EngineDescriptionService` | `getEngineDescription` |
| `IndexHistoryService` | `getIndexHistoryDates`, `getIndexHistoryPage` |

## Особенности ISS

Проверено живьём 2026-12-03, 2026-12-06 и 2026-12-07; учтено в коде:

- Ответ `[{meta}, {блок: [строки]}]` при `iss.json=extended`; без суффикса `.json` ISS отдаёт XML.
- Поиск отдаёт до 100 строк без сортировки по релевантности; параметр `group` игнорируется. Ранжирование и фильтры — на клиенте (`SearchRanker`).
- Неизвестный SECID → HTTP 200 и пустые блоки, не 404.
- Свечи: не более 500 за запрос, без `from` — самые старые. История добирается постранично.
- Дневная свеча — календарный день: в строке обычного дня `close` — последняя сделка вечерней сессии; выходные и праздники дают отдельные строки (`CandleSessionFilter`).
- `aggregates` с `date=сегодня` отвечает пустым блоком — дата не отправляется.
- `indices`: параметр `only_actual=1` оставляет действующие индексы; у исключённых `TILL` в прошлом, но поле не пустое.
- Календарь: `timetable` ставит выходные как рабочие дни (дополнительная сессия), диапазон режется на клиенте, `iss.only=sessions` не работает.
- `dates.json` (даты доступности истории) в extended-виде — `[{"from": "1997-09-22", "till": "2026-12-04"}]`; без истории — `[{"from": null, "till": null}]` при HTTP 200, не ошибка.
- `securities/{SECID}` (specification): пустые `data` блоков — штатный «не найден» (`success=true` с пустой картой); невалидный JSON или отсутствие блока `description`/`boards` — `success=false` (ошибка, как у сырых сервисов).
- `history` — 100 строк за запрос (по умолчанию; `limit` меняет `PAGESIZE`), по возрастанию даты, без `from` — самые старые (IMOEX/SNDX: с 1997-09-22); за пределами `TOTAL` и для неизвестного SECID/площадки — пустой блок и HTTP 200; `history.cursor` (`INDEX`, `TOTAL`, `PAGESIZE`) приходит в том же ответе. Проверено живьём 2026-12-06.
- `securities/{SECID}` (`iss.only=description,boards`): `description.value` — всегда строки (числа и даты тоже), состав полей зависит от типа бумаги — 23–28 имён (у акции — `ISIN`, `ISSUESIZE`, `REGNUMBER`, флаги сессий; у индекса — `CALCMODE`, `INITIALVALUE`, `INITIALD`, `TRADINGSESSION`); порядок — `sort_order` ISS. Проверено живьём 2026-12-07.
- `boards` — 17 колонок: `secid, boardid, title, board_group_id, market_id, market, engine_id, engine, is_traded, decimals, history_from, history_till, listed_from, listed_till, is_primary, currencyid, unit`; флаги и id — JSON int, даты — строки `YYYY-MM-DD`, `history_from/history_till/currencyid` могут быть `null`; `unit` в DTO не переносится. Проверено живьём 2026-12-07.
- Неизвестный SECID → HTTP 200 с пустыми `description.data=[]` и `boards.data=[]`: `getSpecification` возвращает `success=true` с пустыми картами — success не означает наличие бумаги. У активного режима `listed_till` продвигается вместе с датой ответа (равен ей), у делистингового остаётся исторической датой — это бизнес-дата ISS, не отметка синхронизации. Проверено живьём 2026-12-07.
- `engines/{engine}/markets/{market}/boards/{board}/securities/{SECID}` без `iss.only`: ответ содержит блоки `securities`, `marketdata`, `marketdata_yields`, `dataversion`; пустые `securities` и `marketdata` — штатный ответ для неизвестной бумаги, а не ошибка; `getBoardSecuritiesRaw` различает «блока нет» и «пустой» для `marketdata_yields`. Живьём не проверялось (запросы заморожены с 2026-12-07): состав блоков — по legacy-клиенту Yii2 `stocks`, который ждёт все четыре блока.

## Разработка

```bash
composer install
composer test
composer cs-check
composer stan
composer psalm
```

## API Reference

MOEX ISS API: https://iss.moex.com/iss/reference/

## Лицензия

MIT
