-- Миграция для существующей БД (InfinityFree / phpMyAdmin):
-- добавляет поле для прикрепления фото к вопросу.

ALTER TABLE questions
    ADD COLUMN image_path VARCHAR(255) NULL AFTER body;
