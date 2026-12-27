-- Только эксперимент: оставить схему и данные, снять дополнительные индексы ЛР16.
DROP INDEX IF EXISTS idx_tasks_title_trgm;
DROP INDEX IF EXISTS idx_tasks_due_date;
DROP INDEX IF EXISTS idx_auth_tokens_expires;
DROP INDEX IF EXISTS idx_report_requests_user;
DROP INDEX IF EXISTS idx_ai_jobs_user;
DROP INDEX IF EXISTS idx_bookings_user_id_desc;
