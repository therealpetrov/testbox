<?php
/**
 * Редактор формы: настройки, вопросы, публикация.
 */

declare(strict_types=1);

$user = require_user();
$form = form_for_author((int)$formId, (int)$user['id']);
if (!$form) {
    http_response_code(404);
    $errorTitle = 'Форма не найдена';
    $errorText = 'Возможно, форма удалена или принадлежит другому автору.';
    require TB_ROOT . '/app/views/error.php';
    exit;
}

$dbQuestions = load_questions((int)$form['id']);
$maxScore = form_max_score($dbQuestions);
$isPoll = $form['type'] === 'poll';
$locked = (int)$form['locked'] === 1;
$stats = form_stats($form);
$publicUrl = absolute_url('/f/' . $form['token']);

$draft = flash_draft('form_' . $form['id']);
$editTitle = $draft ? ($draft['title'] !== '' ? $draft['title'] : $form['title']) : $form['title'];
$editDescription = $draft ? $draft['description'] : $form['description'];
$editType = ($draft && !$locked) ? $draft['type'] : $form['type'];
$editIsPoll = $editType === 'poll';
$editDurationMinutes = ($draft && !$locked)
    ? (int)$draft['duration_minutes']
    : (int)round(((int)$form['duration_seconds']) / 60);
$editRequireIdentity = ($draft && !$locked)
    ? ((int)($draft['require_identity'] ?? 0) === 1)
    : ((int)($form['require_identity'] ?? 0) === 1);
$editIdentityFields = ($draft && !$locked)
    ? ($draft['identity_fields'] ?? [])
    : form_identity_fields($form);
if ($editRequireIdentity && !$editIdentityFields && !$draft) {
    $editIdentityFields = default_identity_fields();
}
$editShuffle = ($draft && !$locked)
    ? ((int)($draft['shuffle_questions'] ?? 0) === 1)
    : ((int)($form['shuffle_questions'] ?? 0) === 1);
$editShowAnswers = $draft
    ? ((int)($draft['show_answers'] ?? 0) === 1)
    : ((int)($form['show_answers'] ?? 0) === 1);
$editGradingMode = $draft
    ? (string)($draft['grading_mode'] ?? 'none')
    : (string)($form['grading_mode'] ?? 'none');
$editPassPercent = $draft ? (int)($draft['pass_percent'] ?? 60) : (int)($form['pass_percent'] ?? 60);
$editScale5 = $draft ? (int)($draft['scale_5'] ?? 85) : (int)($form['scale_5'] ?? 85);
$editScale4 = $draft ? (int)($draft['scale_4'] ?? 70) : (int)($form['scale_4'] ?? 70);
$editScale3 = $draft ? (int)($draft['scale_3'] ?? 50) : (int)($form['scale_3'] ?? 50);
$questions = ($draft && !$locked) ? $draft['questions'] : $dbQuestions;

$pageTitle = $form['title'] . ' — testbox';
$pageRobots = 'noindex, nofollow';
$ok = flash('ok');
$error = flash('error');

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap" style="padding-block:2rem">

    <nav class="crumbs" aria-label="Хлебные крошки">
        <a href="<?= e(url('/dashboard')) ?>">Мои формы</a>
        <span aria-hidden="true">/</span>
        <span><?= e($form['title']) ?></span>
    </nav>

    <?php if ($ok): ?>
        <div class="alert alert--ok" role="status"><?= e($ok) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert--error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="edit-head">
        <div>
            <div class="edit-head__title">
                <h1 style="margin:0"><?= e($form['title']) ?></h1>
                <span class="badge badge--<?= e($form['status']) ?>"><?= e(status_label($form['status'])) ?></span>
            </div>
            <p class="muted" style="margin:0.4rem 0 0">
                <?= $isPoll ? 'Опрос' : 'Тест' ?> ·
                <?= count($dbQuestions) ?> <?= plural(count($dbQuestions), 'вопрос', 'вопроса', 'вопросов') ?>
                <?php if (!$isPoll): ?>
                    · <?= $maxScore ?> <?= plural($maxScore, 'балл', 'балла', 'баллов') ?>
                    · <?= e(human_duration((int)$form['duration_seconds'])) ?>
                <?php endif; ?>
            </p>
        </div>

        <div class="btn-row">
            <a class="btn" href="<?= e(url('/forms/' . $form['id'] . '/results')) ?>">
                <?= $isPoll ? 'Сводка' : 'Результаты' ?>
            </a>
            <?php if ($form['status'] === 'draft'): ?>
                <form method="post" action="<?= e(url('/forms/' . $form['id'] . '/publish')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn--primary" type="submit" <?= count($dbQuestions) ? '' : 'disabled aria-disabled="true"' ?>>
                        Опубликовать
                    </button>
                </form>
            <?php elseif ($form['status'] === 'published'): ?>
                <form method="post" action="<?= e(url('/forms/' . $form['id'] . '/close')) ?>"
                      onsubmit="return confirm('Закрыть приём ответов? Открытые вкладки тоже перестанут принимать ответы.');">
                    <?= csrf_field() ?>
                    <button class="btn btn--danger" type="submit">Закрыть приём</button>
                </form>
            <?php else: ?>
                <form method="post" action="<?= e(url('/forms/' . $form['id'] . '/reopen')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn" type="submit">Возобновить приём</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($form['status'] === 'draft' && count($dbQuestions) === 0): ?>
        <div class="alert alert--warn" role="status">
            <div>
                <div class="alert__title">Форму нельзя опубликовать без вопросов</div>
                Добавьте хотя бы один вопрос — и кнопка «Опубликовать» станет доступной.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($form['status'] !== 'draft'): ?>
        <div class="link-panel">
            <div>
                <span class="label" style="margin:0">Ссылка для участников</span>
                <code class="link-panel__url" id="public-url"><?= e($publicUrl) ?></code>
            </div>
            <div class="btn-row">
                <button class="btn btn--sm" type="button" data-copy="#public-url">Скопировать ссылку</button>
                <a class="btn btn--sm" href="<?= e(url('/f/' . $form['token'])) ?>" target="_blank" rel="noopener">Открыть</a>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($locked): ?>
                <div class="notice-locked">
            <h2>Структура закреплена</h2>
            <p>По форме уже начата попытка: <?= (int)$stats['attempts'] + (int)$stats['responses'] ?>.
               Вопросы, ключи, баллы, тип и длительность изменить нельзя — иначе результаты разных участков нельзя будет сравнить.</p>
            <p>Нужны правки? Создайте копию без ответов. У исходной формы останутся прежние результаты.</p>
            <form method="post" action="<?= e(url('/forms/' . $form['id'] . '/copy')) ?>" style="margin-top:1rem">
                <?= csrf_field() ?>
                <button class="btn btn--primary" type="submit">Создать копию без ответов</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($editIsPoll): ?>
        <p class="muted" style="margin-bottom:1rem">В опросе нет правильных ответов: участник выбирает один вариант, автор видит сводку голосов.</p>
    <?php endif; ?>

    <?php if (!$locked): ?>
        <details class="card ai-panel" id="ai-panel" data-endpoint="<?= e(url('/forms/' . $form['id'] . '/ai')) ?>" style="margin-bottom:1.5rem">
            <summary class="ai-panel__summary">Сгенерировать вопросы из текста (ИИ Groq)</summary>
            <div class="ai-panel__body">
                <div class="field">
                    <label for="ai-text">Исходный текст (конспект, параграф, статья)</label>
                    <textarea id="ai-text" rows="5" maxlength="12000" placeholder="Вставьте учебный текст — ИИ составит вопросы по его содержанию…"></textarea>
                </div>
                <div class="grid-2" style="align-items:end">
                    <div class="field" style="margin:0">
                        <label for="ai-count">Сколько вопросов создать</label>
                        <select id="ai-count">
                            <option value="3">3 вопроса</option>
                            <option value="5" selected>5 вопросов</option>
                            <option value="7">7 вопросов</option>
                            <option value="10">10 вопросов</option>
                        </select>
                    </div>
                    <?php if (!$editIsPoll): ?>
                        <div class="field" style="margin:0">
                            <span class="label">Типы вопросов</span>
                            <div class="btn-row" style="gap:0.75rem">
                                <label class="check-label"><input type="checkbox" value="single" data-ai-kind checked><span>Один вариант</span></label>
                                <label class="check-label"><input type="checkbox" value="multi" data-ai-kind checked><span>Несколько</span></label>
                                <label class="check-label"><input type="checkbox" value="order" data-ai-kind><span>Порядок</span></label>
                                <label class="check-label"><input type="checkbox" value="match" data-ai-kind><span>Пары</span></label>
                                <label class="check-label"><input type="checkbox" value="short" data-ai-kind checked><span>Короткий</span></label>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="alert alert--error" id="ai-error" role="alert" hidden style="margin-top:1rem;margin-bottom:0">
                    <div><div class="alert__title">Не удалось сгенерировать</div><span id="ai-error-text"></span></div>
                </div>
                <div class="alert alert--ok" id="ai-ok" role="status" hidden style="margin-top:1rem;margin-bottom:0">
                    <span id="ai-ok-text"></span>
                </div>
                <div class="btn-row" style="margin-top:1rem">
                    <button class="btn btn--primary" type="button" id="ai-generate-btn">Сгенерировать вопросы</button>
                    <span class="hint" style="margin:0">Готовые вопросы добавятся ниже — их можно отредактировать перед сохранением.</span>
                </div>
            </div>
        </details>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/forms/' . $form['id'])) ?>" id="editor" class="editor" data-locked="<?= $locked ? '1' : '0' ?>" data-type="<?= e($editType) ?>" data-upload="<?= e(url('/forms/' . $form['id'] . '/upload')) ?>">
        <?= csrf_field() ?>

        <section class="card editor__settings">
            <h2 class="card__title">Настройки</h2>

            <div class="field">
                <label for="title">Название</label>
                <input type="text" id="title" name="title" value="<?= e($editTitle) ?>" maxlength="190" required <?= $locked ? 'readonly' : '' ?>>
            </div>

            <div class="field">
                <label for="description">Описание для участника <span class="muted">(необязательно)</span></label>
                <textarea id="description" name="description" maxlength="1000" <?= $locked ? 'readonly' : '' ?>><?= e($editDescription) ?></textarea>
                <p class="hint">Показывается на странице перед началом.</p>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="type">Тип формы</label>
                    <select id="type" name="type" <?= $locked ? 'disabled' : '' ?>>
                        <option value="test" <?= $editIsPoll ? '' : 'selected' ?>>Тест с баллами</option>
                        <option value="poll" <?= $editIsPoll ? 'selected' : '' ?>>Опрос без оценки</option>
                    </select>
                    <?php if ($locked): ?><input type="hidden" name="type" value="<?= e($editType) ?>"><?php endif; ?>
                    <p class="hint">В опросе остаются только вопросы с одним вариантом.</p>
                </div>

                <?php if (!$editIsPoll): ?>
                <div class="field">
                    <label for="duration">Длительность теста, минут</label>
                    <input type="number" id="duration" name="duration_minutes" min="0" max="600"
                           value="<?= $editDurationMinutes ?>" <?= $locked ? 'readonly' : '' ?>>
                    <p class="hint">0 — без ограничения. Отсчёт идёт с нажатия «Начать тест».</p>
                </div>
                <?php endif; ?>
            </div>

            <div class="field" style="margin-top:0.25rem">
                <label for="require-identity">Участие</label>
                <select id="require-identity" name="require_identity" <?= $locked ? 'disabled' : '' ?>>
                    <option value="0" <?= $editRequireIdentity ? '' : 'selected' ?>>Анонимно — без ввода имени</option>
                    <option value="1" <?= $editRequireIdentity ? 'selected' : '' ?>>С указанием данных (имя, фамилия, класс…)</option>
                </select>
                <?php if ($locked): ?><input type="hidden" name="require_identity" value="<?= $editRequireIdentity ? '1' : '0' ?>"><?php endif; ?>
                <p class="hint">Если включить сбор данных, участник заполнит указанные поля перед началом.</p>
            </div>

            <div class="field identity-box" id="identity-box" <?= $editRequireIdentity ? '' : 'hidden' ?>>
                <span class="label">Какие поля заполняет участник</span>
                <div class="opt-list" data-identity-fields>
                    <?php foreach ($editIdentityFields as $fieldLabel): ?>
                        <div class="opt-row opt-row--plain">
                            <input type="text" class="opt-row__input" name="identity_fields[]" value="<?= e($fieldLabel) ?>"
                                   maxlength="80" placeholder="Например: Имя, Фамилия или Класс"
                                   aria-label="Название поля участника" <?= $locked ? 'readonly' : '' ?>>
                            <?php if (!$locked): ?>
                                <button class="btn btn--quiet btn--sm" type="button" data-remove-row>Удалить</button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (!$locked): ?>
                    <div class="btn-row">
                        <button class="btn btn--quiet btn--sm" type="button" data-add-identity-field>+ Добавить поле</button>
                        <span class="hint" style="margin:0">Например: Имя, Фамилия, Класс или Группа.</span>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!$editIsPoll): ?>
                <div class="grid-2" style="margin-top:0.5rem">
                    <div class="field">
                        <label for="grading-mode">Оценивание</label>
                        <select id="grading-mode" name="grading_mode">
                            <option value="none" <?= $editGradingMode === 'none' ? 'selected' : '' ?>>Только баллы и проценты</option>
                            <option value="pass" <?= $editGradingMode === 'pass' ? 'selected' : '' ?>>Зачёт / Незачёт</option>
                            <option value="scale5" <?= $editGradingMode === 'scale5' ? 'selected' : '' ?>>5-балльная шкала (2–5)</option>
                        </select>
                    </div>

                    <div class="field" id="pass-box" <?= $editGradingMode === 'pass' ? '' : 'hidden' ?>>
                        <label for="pass-percent">Порог для «Зачёта», %</label>
                        <input type="number" id="pass-percent" name="pass_percent" min="1" max="100" value="<?= $editPassPercent ?>">
                    </div>
                </div>

                <div class="grid-3" id="scale5-box" <?= $editGradingMode === 'scale5' ? '' : 'hidden' ?> style="margin-bottom:1rem">
                    <div class="field" style="margin:0">
                        <label for="scale-5">От % на «5»</label>
                        <input type="number" id="scale-5" name="scale_5" min="1" max="100" value="<?= $editScale5 ?>">
                    </div>
                    <div class="field" style="margin:0">
                        <label for="scale-4">От % на «4»</label>
                        <input type="number" id="scale-4" name="scale_4" min="1" max="100" value="<?= $editScale4 ?>">
                    </div>
                    <div class="field" style="margin:0">
                        <label for="scale-3">От % на «3»</label>
                        <input type="number" id="scale-3" name="scale_3" min="1" max="100" value="<?= $editScale3 ?>">
                    </div>
                </div>

                <div class="check-row">
                    <label class="check-label">
                        <input type="checkbox" name="shuffle_questions" value="1" <?= $editShuffle ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
                        <span>Перемешивать порядок вопросов для каждого участника</span>
                    </label>
                    <?php if ($locked && $editShuffle): ?><input type="hidden" name="shuffle_questions" value="1"><?php endif; ?>

                    <label class="check-label">
                        <input type="checkbox" name="show_answers" value="1" <?= $editShowAnswers ? 'checked' : '' ?>>
                        <span>Показывать участнику правильные ответы после завершения теста</span>
                    </label>
                </div>
            <?php endif; ?>
        </section>

        <div class="editor__questions" id="questions">
            <?php foreach ($questions as $qi => $q): ?>
                <?php require TB_ROOT . '/app/views/question_editor.php'; ?>
            <?php endforeach; ?>
        </div>

        <p class="empty-questions" id="empty-questions" <?= $questions ? 'hidden' : '' ?>>
            Вопросов пока нет. Добавьте первый — например, с выбором одного варианта.
        </p>

        <?php if (!$locked): ?>
            <div class="editor__actions">
                <div class="btn-row">
                    <?php if ($editIsPoll): ?>
                        <button class="btn" type="button" data-add-question="single">Добавить вопрос</button>
                    <?php else: ?>
                        <button class="btn" type="button" data-add-question="single">+ Один вариант</button>
                        <button class="btn" type="button" data-add-question="multi">+ Несколько вариантов</button>
                        <button class="btn" type="button" data-add-question="order">+ Порядок действий</button>
                        <button class="btn" type="button" data-add-question="match">+ Сопоставление пар</button>
                        <button class="btn" type="button" data-add-question="short">+ Короткий ответ</button>
                    <?php endif; ?>
                </div>
                <div class="btn-row">
                    <button class="btn btn--primary" type="submit">Сохранить</button>
                </div>
            </div>
        <?php endif; ?>
    </form>

    <section class="danger-zone">
        <form method="post" action="<?= e(url('/forms/' . $form['id'] . '/delete')) ?>"
              onsubmit="return confirm('Удалить форму вместе с вопросами и ответами? Действие необратимо.');">
            <?= csrf_field() ?>
            <button class="btn btn--danger btn--sm" type="submit">Удалить форму</button>
            <span class="hint">Удаляются вопросы, ответы и результаты.</span>
        </form>
    </section>
</div>

<template id="tpl-question-single"><?php $q = null; $qi = '__QI__'; $kind = 'single'; require TB_ROOT . '/app/views/question_editor.php'; ?></template>
<template id="tpl-question-multi"><?php $q = null; $qi = '__QI__'; $kind = 'multi'; require TB_ROOT . '/app/views/question_editor.php'; ?></template>
<template id="tpl-question-order"><?php $q = null; $qi = '__QI__'; $kind = 'order'; require TB_ROOT . '/app/views/question_editor.php'; ?></template>
<template id="tpl-question-match"><?php $q = null; $qi = '__QI__'; $kind = 'match'; require TB_ROOT . '/app/views/question_editor.php'; ?></template>
<template id="tpl-question-short"><?php $q = null; $qi = '__QI__'; $kind = 'short'; require TB_ROOT . '/app/views/question_editor.php'; ?></template>
<template id="tpl-option"><?php $pre = 'q[__QI__]'; $oi = '__OI__'; $opt = null; $optMode = 'single'; $isOrder = false; require TB_ROOT . '/app/views/option_editor.php'; ?></template>
<template id="tpl-option-multi"><?php $pre = 'q[__QI__]'; $oi = '__OI__'; $opt = null; $optMode = 'multi'; $isOrder = false; require TB_ROOT . '/app/views/option_editor.php'; ?></template>
<template id="tpl-option-short"><?php $pre = 'q[__QI__]'; $oi = '__OI__'; $opt = null; $optMode = 'short'; $isOrder = false; require TB_ROOT . '/app/views/option_editor.php'; ?></template>
<template id="tpl-order-item"><?php $pre = 'q[__QI__]'; $oi = '__OI__'; $opt = null; $optMode = 'order'; $isOrder = true; require TB_ROOT . '/app/views/option_editor.php'; ?></template>
<template id="tpl-right"><?php $pre = 'q[__QI__]'; $ri = '__RI__'; $right = null; require TB_ROOT . '/app/views/right_editor.php'; ?></template>
<template id="tpl-pair"><?php $pre = 'q[__QI__]'; $pi = '__PI__'; $pair = null; $rightOptions = []; $correctKey = ''; require TB_ROOT . '/app/views/pair_editor.php'; ?></template>
<template id="tpl-identity-field"><div class="opt-row opt-row--plain"><input type="text" class="opt-row__input" name="identity_fields[]" value="" maxlength="80" placeholder="Например: Имя, Фамилия или Класс" aria-label="Название поля участника"><button class="btn btn--quiet btn--sm" type="button" data-remove-row>Удалить</button></div></template>

<?php if (!$locked): ?>
<script src="<?= e(asset_url('/assets/editor.js')) ?>" defer></script>
<?php endif; ?>

<?php require TB_ROOT . '/app/views/footer.php'; ?>