-- testbox — схема базы данных MySQL / MariaDB
-- Импортируется через phpMyAdmin (InfinityFree) или командой:
--   mysql -u user -p dbname < schema.sql

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email         VARCHAR(190) NOT NULL,
    pass_hash     VARCHAR(255) NOT NULL,
    created_at    DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Форма: тест или опрос
CREATE TABLE IF NOT EXISTS forms (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          INT UNSIGNED NOT NULL,
    title            VARCHAR(190) NOT NULL,
    description      TEXT         NULL,
    type             ENUM('test','poll') NOT NULL DEFAULT 'test',
    status           ENUM('draft','published','closed') NOT NULL DEFAULT 'draft',
    duration_seconds INT UNSIGNED NOT NULL DEFAULT 600, -- 0 = без ограничения
    require_identity TINYINT(1)   NOT NULL DEFAULT 0,   -- 0 = анонимно, 1 = запрос данных участника
    identity_fields  TEXT         NULL,                 -- JSON-массив полей (Имя, Фамилия, Класс)
    shuffle_questions TINYINT(1)  NOT NULL DEFAULT 0,   -- 1 = перемешивать порядок вопросов
    show_answers     TINYINT(1)   NOT NULL DEFAULT 0,   -- 1 = показывать разбор участнику после сдачи
    grading_mode     ENUM('none','pass','scale5') NOT NULL DEFAULT 'none',
    pass_percent     TINYINT UNSIGNED NOT NULL DEFAULT 60,
    scale_5          TINYINT UNSIGNED NOT NULL DEFAULT 85,
    scale_4          TINYINT UNSIGNED NOT NULL DEFAULT 70,
    scale_3          TINYINT UNSIGNED NOT NULL DEFAULT 50,
    token            CHAR(16)     NOT NULL,             -- часть ссылки для участников
    -- 1 = структура зафиксирована, потому что есть принятые ответы
    locked           TINYINT(1)   NOT NULL DEFAULT 0,
    -- снимок настроек на момент первой попытки (для проверки подмены)
    started_at       DATETIME     NULL,
    published_at     DATETIME     NULL,
    created_at       DATETIME     NOT NULL,
    updated_at       DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_forms_token (token),
    KEY idx_forms_user (user_id),
    CONSTRAINT fk_forms_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Вопросы. Для опроса используется только kind='single'.
CREATE TABLE IF NOT EXISTS questions (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    form_id   INT UNSIGNED NOT NULL,
    kind      ENUM('single','order','match','multi','short') NOT NULL DEFAULT 'single',
    body      TEXT         NOT NULL,
    image_path VARCHAR(255) NULL,
    points    SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    position  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_questions_form (form_id, position),
    CONSTRAINT fk_questions_form FOREIGN KEY (form_id) REFERENCES forms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Варианты ответа (single) и элементы ранжирования (order).
-- is_correct: у single — верный вариант; у order — не используется.
CREATE TABLE IF NOT EXISTS options (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    question_id INT UNSIGNED NOT NULL,
    body        VARCHAR(190) NOT NULL,
    is_correct  TINYINT(1)   NOT NULL DEFAULT 0,
    position    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_options_question (question_id, position),
    CONSTRAINT fk_options_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Пары для сопоставления. correct_option_id — правая часть, верная для левой.
CREATE TABLE IF NOT EXISTS matches (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    question_id       INT UNSIGNED NOT NULL,
    left_body         VARCHAR(190) NOT NULL,
    correct_option_id INT UNSIGNED NOT NULL,
    position          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_matches_question (question_id, position),
    CONSTRAINT fk_matches_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Попытка прохождения теста. Время окончания фиксируется сервером.
CREATE TABLE IF NOT EXISTS attempts (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    form_id    INT UNSIGNED NOT NULL,
    web_token  CHAR(32)     NOT NULL,     -- хранится в cookie участника
    participant_json TEXT   NULL,         -- данные участника (если форма не анонимная)
    started_at DATETIME     NOT NULL,
    ends_at    DATETIME     NOT NULL,
    status     ENUM('active','submitted','expired') NOT NULL DEFAULT 'active',
    score      SMALLINT UNSIGNED NULL,
    max_score  SMALLINT UNSIGNED NULL,
    submitted_at DATETIME   NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attempts_token (web_token),
    KEY idx_attempts_form (form_id),
    CONSTRAINT fk_attempts_form FOREIGN KEY (form_id) REFERENCES forms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ответы участника: разбор по каждому вопросу
CREATE TABLE IF NOT EXISTS attempt_answers (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    attempt_id  INT UNSIGNED NOT NULL,
    question_id INT UNSIGNED NOT NULL,
    answer_json TEXT         NOT NULL,
    is_correct  TINYINT(1)   NOT NULL DEFAULT 0,
    points      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attempt_answer (attempt_id, question_id),
    CONSTRAINT fk_answers_attempt FOREIGN KEY (attempt_id) REFERENCES attempts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ответ на опрос (оценки нет, только голоса)
CREATE TABLE IF NOT EXISTS poll_responses (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    form_id    INT UNSIGNED NOT NULL,
    participant_json TEXT   NULL,
    created_at DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY idx_poll_form (form_id),
    CONSTRAINT fk_poll_form FOREIGN KEY (form_id) REFERENCES forms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS poll_answers (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    response_id INT UNSIGNED NOT NULL,
    question_id INT UNSIGNED NOT NULL,
    option_id   INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_poll_answers_response (response_id),
    KEY idx_poll_answers_option (option_id),
    CONSTRAINT fk_poll_answers_response FOREIGN KEY (response_id) REFERENCES poll_responses (id) ON DELETE CASCADE,
    CONSTRAINT fk_poll_answers_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;