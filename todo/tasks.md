# Задачи MOEX Core

## P0 - Критично для ребалансировки

### 1. Исторические свечи
**Оценка:** 3h

**Endpoint:**
```
GET /engines/stock/markets/shares/securities/{SECID}/candles.json
  ?from=YYYY-MM-DD&till=YYYY-MM-DD&interval=24
```

**Задачи:**
- [ ] `MoexIssComponentInterface::getCandles(ticker, from, to, interval)`
- [ ] `MoexIssComponent::getCandles()`
- [ ] `Service/Security/Dto/CandleDto.php`
- [ ] `Service/Security/Dto/GetCandlesResult.php`
- [ ] `Service/Security/SecurityService::getCandles()`
- [ ] Команда `candles <ticker> --from=... --to=...`

**Пример:**
```bash
./bin/moex candles SBER --from=2024-01-01 --to=2024-12-31
```

---

### 2. Сектор инструмента
**Оценка:** 2h

**Задачи:**
- [x] Добавить поле `sector` в `SecuritySpecificationDto` (2026-12-06, ветка feat/skill-parity)
- [x] Парсить `SECTNAME` из API (у акций поля нет — `null`; есть в `description` целиком)

---

### 3. Вес бумаги в индексе
**Оценка:** 2h

**Endpoint:**
```
GET /statistics/engines/stock/markets/index/analytics/{INDEXID}.json?secid={SECID}
```

**Задачи:**
- [ ] `MoexIssComponent::getIndexWeight(secid, indexid)`
- [ ] `Service/Index/IndexServiceInterface.php`
- [ ] `Service/Index/IndexService.php`
- [ ] `Service/Index/Dto/IndexWeightDto.php`
- [ ] Команда `index:weight <ticker> <index>`

**Пример:**
```bash
./bin/moex index:weight SBER IMOEX
# SBER в IMOEX: 10.52%
```

---

## P1 - Важно

### 4. Торговый календарь ✅
**Оценка:** 2h

**Endpoint:**
```
GET /engines/stock/trading.json
```

**Возвращает:**
- Расписание торгов по рынкам
- Аукционы открытия/закрытия
- Вечерняя сессия
- Клиринг

**Задачи:**
- [x] `Service/Schedule/ScheduleServiceInterface.php`
- [x] `Service/Schedule/ScheduleService.php`
- [x] `Service/Schedule/Dto/TradingSessionDto.php`
- [x] `Service/Schedule/Dto/ScheduleResult.php`
- [x] Команда `schedule [--engine=stock] [--market=shares]`
- [ ] Тесты

**Пример:**
```bash
./bin/moex schedule --engine=stock --market=shares
# STOCK / Акции
#   Main session: 10:00 - 18:40
#   Evening session: 19:00 - 23:50
```

---

### 5. История индекса (свечи)
**Оценка:** 3h

Не заменяется разделом 6: здесь свечи индекса (`candles`, reference 35), а не ряд `history` (reference 63). Остаётся открытым.

**Endpoint:**
```
GET /engines/stock/markets/index/securities/{INDEXID}/candles.json
```

**Задачи:**
- [ ] `MoexIssComponent::getIndexCandles(indexid, from, to)`
- [ ] Команда `index:history <index> --from=... --to=...`

**Пример:**
```bash
./bin/moex index:history IMOEX --from=2024-01-01 --to=2024-12-31
```

---

### 5. Состав индекса
**Оценка:** 2h

**Endpoint:**
```
GET /statistics/engines/stock/markets/index/analytics/{INDEXID}.json
```

**Задачи:**
- [ ] `MoexIssComponent::getIndexComposition(indexid)`
- [ ] `Service/Index/Dto/IndexCompositionDto.php`
- [ ] Команда `index:composition <index>`

**Пример:**
```bash
./bin/moex index:composition IMOEX
# 1. LKOH  14.46%
# 2. SBER  10.52%
# 3. GAZP   9.56%
```

---

### 6. История индексов ISS (reference 61/63)
**Оценка:** 2h

**Endpoint:**
```
GET /history/engines/{engine}/markets/{market}/boards/{board}/securities/{SECID}/dates.json   # reference 61
GET /history/engines/{engine}/markets/{market}/boards/{board}/securities/{SECID}.json?from=YYYY-MM-DD&start=0   # reference 63
```

**Задачи:**
- [x] `Service/Index/IndexHistoryServiceInterface.php` и `IndexHistoryService.php` (2026-12-06, ветка feat/index-history-raw) — сырые блоки `dates`, `history`, `history.cursor`
- [x] `Service/Index/Dto/IndexHistoryDatesRawDto.php` и `IndexHistoryPageRawDto.php` — строки без кастов, `request` — путь и параметры запроса
- [x] Тесты `tests/Service/Index/IndexHistoryServiceTest.php` — payload живых ответов (проверено 2026-12-06)

---

### 7. `IssBlocks::rows()`: проверять, что блок — список
**Оценка:** 1h

Унаследовано от прежних `findBlockRows()` и зафиксировано при ревью PR #13: проверяется только `is_array`, поэтому
ассоциативный блок (например, plain-ответ `{columns, data}` без `iss.json=extended` или `{}`) вернётся как «строки»,
а тип `list<array<string, null|scalar>>` в DTO введёт потребителя в заблуждение.

**Задачи:**
- [ ] `IssBlocks::rows()` и `IssBlocks::tryRows()` (tryRows добавлен 2026-12-09 — необязательный блок): после `is_array` проверять `array_is_list` и бросать `InfrastructureException` с тем же текстом «is not a list of rows»
- [ ] Тесты для всех потребителей: `IndexAnalyticsService`, `EngineDescriptionService`, `IndexHistoryService`
- [ ] Сверить потребителей в `stocks2` (`FetchMoexIndexesService`, `FetchMoexWorkdaysService`): блок `{}` вместо списка сегодня не встречается в живых ответах

---

### 8. Сырые строки блоков режима торгов (reference 53)

По запросу consuming-проекта `stocks2` — паритет с legacy `exchange/moex/securities/marketdata` (срез №13):
типизированный `getTradeData` того же ресурса режет колонки (`iss.only`, `*.columns`) и кастует значения.

**Endpoint:**
```
GET /engines/{engine}/markets/{market}/boards/{board}/securities/{SECID}.json   # без query-параметров
```

**Задачи:**
- [x] `SecurityServiceInterface::getBoardSecuritiesRaw(security, engine, market, board)` и `SecurityService::getBoardSecuritiesRaw()` (2026-12-09, ветка feat/board-securities-raw) — блоки `securities`, `marketdata`, `marketdata_yields`, `dataversion` без фильтров колонок; `success=false` при отсутствии или битости `securities`/`marketdata`, отсутствие `marketdata_yields`/`dataversion` — не ошибка (`marketdataYieldsPresent=false`, список пуст)
- [x] `Service/Security/BoardSecuritiesRawResult.php` и `Dto/BoardSecuritiesRawDto.php` — строка как карта имя → значение без кастов, `secid`/`boardid` для матчинга писателем
- [x] `IssBlocks::tryRows()` — строки необязательного блока или `null`; `rows()` делегирует ему без изменения поведения
- [x] Тесты `tests/Service/Security/SecurityServiceTest.php` — 15 сценариев на фикстурах extended-вида (живой ответ заморожен с 2026-12-07, не проверялся)

---

## Структура сервисов

Актуально на 2026-12-09:

```
src/Service/
├── Security/           # SecurityService: поиск с ранжированием, спецификация, торговые данные, aggregates, indices,
│                       #   сырые строки блоков режима торгов (getBoardSecuritiesRaw)
├── Candle/             # CandleService: страницы свечей, CandleSessionFilter
├── Schedule/           # ScheduleService: торговый календарь, рабочие дни
├── Engine/             # EngineDescriptionService: сырые блоки engine / timetable / dailytable
└── Index/              # Сырые блоки ISS без кастов
    ├── IndexAnalyticsService.php    # reference 146/147: список индексов, состав индекса
    ├── IndexHistoryService.php      # reference 61/63: dates.json, страницы history + history.cursor
    └── Dto/
```

Общий разбор ответа ISS — `src/Component/Moex/IssBlocks.php`.

---

## Команды

| Команда | Описание | Приоритет | Статус |
|---------|----------|-----------|--------|
| `candles <ticker>` | Исторические свечи | P0 | |
| `index:weight <ticker> <index>` | Вес в индексе | P0 | |
| `schedule` | Торговый календарь | P1 | ✅ |
| `index:history <index>` | Свечи индекса (раздел 5) | P1 | не начато; ряд `history` (reference 63) доступен библиотечно — `IndexHistoryService`, CLI-команды нет |
| `index:composition <index>` | Состав индекса | P1 | |

---

## Итого

| Приоритет | Задачи | Время |
|-----------|--------|-------|
| P0 | 3 задачи | 7h |
| P1 | 2 задачи | 5h |
| **Всего** | **5 задач** | **12h** |

Вне начального плана (по запросу consuming-проектов): раздел 6 (история индексов ISS, reference 61/63) — сделан 2026-12-06 (PR #13); раздел 2 (сектор инструмента) — сделан 2026-12-06 (PR #12); спецификация инструмента — идентификаторы площадок (`secId`, `boardGroupId`, `marketId`, `engineId`) и `boardsInIssOrder` для паритета с legacy `securities/refresh` — сделано 2026-12-07; hardening getSpecification — decode/отсутствие блока → success=false (2026-12-08); раздел 8 (сырые строки блоков режима торгов, `getBoardSecuritiesRaw`) — сделан 2026-12-09 по запросу `stocks2` (паритет с legacy `securities/marketdata`).
