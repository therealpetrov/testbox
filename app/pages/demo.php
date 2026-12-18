<?php
/**
 * Страница «Пример»: показывает реальный сценарий вместо обещаний.
 */

declare(strict_types=1);

$pageTitle = 'Пример — testbox';
$pageDescription = 'Демонстрационный тест testbox: посмотрите, как работают вопросы, серверный таймер, проверка ключей и защита от повторного прохождения.';
$demoForm = q_one(
    "SELECT f.* FROM forms f WHERE f.status = 'published' AND f.type = 'test' AND f.token IS NOT NULL
     AND EXISTS (SELECT 1 FROM questions q WHERE q.form_id = f.id)
     ORDER BY f.id ASC LIMIT 1"
);

require TB_ROOT . '/app/views/header.php';
?>
<div class="wrap" style="padding-block:2.5rem">
    <p class="eyebrow">Пример</p>
    <h1>Один сценарий от старта до балла</h1>
    <p class="muted" style="max-width:65ch">Ниже — путь участника на реальной форме. Ничего не нужно настраивать: пройдите тест сами и посмотрите, что вернёт сервер.</p>

    <ol class="scenario">
        <li>
            <span class="scenario__num" aria-hidden="true">1</span>
            <div>
                <h2>Автор собирает три вопроса</h2>
                <p>Один вариант на 1 балл, порядок действий на 2 балла и сопоставление пар на 3 балла. Длительность — 10 минут. Всё задаётся в редакторе формы.</p>
            </div>
        </li>
        <li>
            <span class="scenario__num" aria-hidden="true">2</span>
            <div>
                <h2>Участник открывает ссылку</h2>
                <p>Без регистрации. Жмёт «Начать тест» — сервер запоминает время окончания попытки. Перезагрузка страницы отсчёт не перезапускает.</p>
            </div>
        </li>
        <li>
            <span class="scenario__num" aria-hidden="true">3</span>
            <div>
                <h2>Сервер проверяет ответы</h2>
                <p>Ключи остаются на сервере. Вопрос засчитывается целиком: полный балл или ноль. Итог виден участнику, разбор по вопросам — автору.</p>
            </div>
        </li>
        <li>
            <span class="scenario__num" aria-hidden="true">4</span>
            <div>
                <h2>Структура закрепляется</h2>
                <p>После первой начатой попытки баллы, ключи и длительность изменить нельзя. Сервер отклонит такое сохранение, а результаты останутся прежними.</p>
            </div>
        </li>
    </ol>

    <?php if ($demoForm): ?>
        <div class="start-panel">
            <h2>Демо-тест</h2>
            <p><?= e($demoForm['title']) ?> — <?= (int)form_summary((int)$demoForm['id'])['total'] ?> вопроса,
               <?= form_max_score(load_questions((int)$demoForm['id'])) ?> баллов,
               <?= e(human_duration((int)$demoForm['duration_seconds'])) ?>.</p>
            <div class="btn-row" style="margin-top:1rem">
                <a class="btn btn--primary" href="<?= e(url('/f/' . $demoForm['token'])) ?>">Открыть демо-тест</a>
            </div>
            <p class="hint">Одна попытка на браузер. Чтобы пройти заново, откройте ссылку в приватном окне.</p>
        </div>
    <?php else: ?>
        <div class="empty">
            <h2>Демо-тест ещё не опубликован</h2>
            <p>Автор не создал ни одной опубликованной формы. Зарегистрируйтесь и соберите свой тест — это займёт несколько минут.</p>
            <div class="btn-row" style="justify-content:center;margin-top:1rem">
                <a class="btn btn--primary" href="<?= e(url('/register')) ?>">Создать свой тест</a>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php require TB_ROOT . '/app/views/footer.php'; ?>