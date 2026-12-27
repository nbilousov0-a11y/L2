-- @query 7. Популярные туристические направления
SELECT JSONExtractString(details,'destination') AS destination,count() AS total FROM events WHERE type='offer_view' GROUP BY destination ORDER BY total DESC;
-- @query 8. Динамика бронирований
SELECT toDate(occurred_at) AS day,count() AS total FROM events WHERE type='booking_created' GROUP BY day ORDER BY day;
-- @query 9. Состояние обработки бронирований
SELECT type,count() AS total FROM events WHERE type IN ('booking_created','booking_confirmed','booking_cancelled') GROUP BY type ORDER BY total DESC;
