-- sql/analytics.sql — SQL-запросы анализа журнала событий

-- @query 0. Пример (ГОТОВО): сколько событий и какая доля ошибок по дням (последние 7 дней)
SELECT occurred_at::date AS day,
       COUNT(*) AS total,
       COUNT(*) FILTER (WHERE category = 'system') AS errors,
       ROUND(100.0 * COUNT(*) FILTER (WHERE category = 'system') / COUNT(*), 2) AS error_percent
FROM events
WHERE occurred_at >= now() - interval '7 days'
GROUP BY day
ORDER BY day;

-- @query 1. (TODO 4.1) Количество событий каждого типа (от самых частых)
SELECT type,
       COUNT(*) AS total
FROM events
GROUP BY type
ORDER BY total DESC;

-- @query 2. (TODO 4.2) Пять самых активных участников (сколько действий выполнил каждый)
SELECT u.name,
       u.role,
       COUNT(e.id) AS actions
FROM events e
JOIN users u ON u.id = e.user_id
GROUP BY u.id, u.name, u.role
ORDER BY actions DESC
LIMIT 5;

-- @query 3. (TODO 4.3) Количество событий по дням за последние 14 дней
SELECT occurred_at::date AS day,
       COUNT(*) AS total
FROM events
WHERE occurred_at >= now() - interval '14 days'
GROUP BY day
ORDER BY day ASC;

-- @query 4. (TODO 4.4) Распределение событий по категориям (число и доля в процентах)
SELECT category,
       COUNT(*) AS total,
       ROUND(100.0 * COUNT(*) / SUM(COUNT(*)) OVER (), 1) AS percent
FROM events
GROUP BY category
ORDER BY total DESC;

-- @query 5. (TODO 5.1) Свой запрос: активность по часам суток (когда больше всего событий)
SELECT EXTRACT(HOUR FROM occurred_at)::int AS hour,
       COUNT(*) AS total
FROM events
GROUP BY hour
ORDER BY hour ASC;