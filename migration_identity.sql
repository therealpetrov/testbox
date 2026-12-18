-- Миграция для существующей БД (InfinityFree / phpMyAdmin):
-- добавляет поддержку неанонимных форм с настраиваемыми полями участника.

ALTER TABLE forms
    ADD COLUMN require_identity TINYINT(1) NOT NULL DEFAULT 0 AFTER duration_seconds,
    ADD COLUMN identity_fields TEXT NULL AFTER require_identity;

ALTER TABLE attempts
    ADD COLUMN participant_json TEXT NULL AFTER web_token;

ALTER TABLE poll_responses
    ADD COLUMN participant_json TEXT NULL AFTER form_id;
