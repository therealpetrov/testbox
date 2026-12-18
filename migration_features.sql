-- Миграция для существующей БД (InfinityFree / phpMyAdmin) после migration_identity.sql:
-- добавляет новые типы вопросов, перемешивание, показ разбора и шкалу оценок.

ALTER TABLE forms
    ADD COLUMN shuffle_questions TINYINT(1) NOT NULL DEFAULT 0 AFTER identity_fields,
    ADD COLUMN show_answers TINYINT(1) NOT NULL DEFAULT 0 AFTER shuffle_questions,
    ADD COLUMN grading_mode ENUM('none','pass','scale5') NOT NULL DEFAULT 'none' AFTER show_answers,
    ADD COLUMN pass_percent TINYINT UNSIGNED NOT NULL DEFAULT 60 AFTER grading_mode,
    ADD COLUMN scale_5 TINYINT UNSIGNED NOT NULL DEFAULT 85 AFTER pass_percent,
    ADD COLUMN scale_4 TINYINT UNSIGNED NOT NULL DEFAULT 70 AFTER scale_5,
    ADD COLUMN scale_3 TINYINT UNSIGNED NOT NULL DEFAULT 50 AFTER scale_4;

ALTER TABLE questions
    MODIFY COLUMN kind ENUM('single','order','match','multi','short') NOT NULL DEFAULT 'single';
