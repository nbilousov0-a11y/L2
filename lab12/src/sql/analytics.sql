-- @query 0. Пример: доля ошибок по дням
SELECT occurred_at::date AS day, COUNT(*) AS total, ROUND(100.0 * COUNT(*) FILTER (WHERE type = 'server_error') / COUNT(*), 2) AS error_percent FROM events WHERE occurred_at >= now() - interval '7 days' GROUP BY occurred_at::date ORDER BY day ASC;

-- @query 1. Количество событий каждого типа
SELECT type, COUNT(*) AS total FROM events GROUP BY type ORDER BY total DESC;

-- @query 2. Пять самых активных участников
SELECT u.name, u.role, COUNT(e.id) AS actions FROM events e JOIN users u ON u.id = e.user_id GROUP BY u.id, u.name, u.role ORDER BY actions DESC LIMIT 5;

-- @query 3. Количество событий по дням за 14 дней
SELECT occurred_at::date AS day, COUNT(*) AS total FROM events WHERE occurred_at >= now() - interval '14 days' GROUP BY occurred_at::date ORDER BY day ASC;

-- @query 4. Распределение по категориям
SELECT category, COUNT(*) AS total, ROUND(100.0 * COUNT(*) / SUM(COUNT(*)) OVER (), 2) AS percent FROM events GROUP BY category ORDER BY total DESC;

-- @query 5. Активность по часам суток
SELECT EXTRACT(HOUR FROM occurred_at)::int AS hour, COUNT(*) AS total FROM events GROUP BY hour ORDER BY hour;