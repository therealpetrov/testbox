<?php
/**
 * Действия над формой: publish, close, reopen, copy, delete.
 * Ожидает $formId и $formAction (из роутера).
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

$action = $formAction ?? '';
$summary = form_summary((int)$form['id']);

switch ($action) {
    case 'publish':
        if ($summary['total'] === 0) {
            flash('error', 'Сначала добавьте хотя бы один вопрос.');
            redirect('/forms/' . $form['id']);
        }
        if ($form['status'] === 'published') {
            flash('ok', 'Форма уже опубликована.');
            redirect('/forms/' . $form['id']);
        }
        q(
            'UPDATE forms SET status = "published", published_at = COALESCE(published_at, ?), updated_at = ? WHERE id = ?',
            [now(), now(), $form['id']]
        );
        flash('ok', 'Форма опубликована. Скопируйте ссылку и отправьте участникам.');
        break;

    case 'close':
        q('UPDATE forms SET status = "closed", updated_at = ? WHERE id = ?', [now(), $form['id']]);
        flash('ok', 'Приём ответов закрыт. Открытые вкладки тоже больше не принимают ответы.');
        break;

    case 'reopen':
        q('UPDATE forms SET status = "published", updated_at = ? WHERE id = ?', [now(), $form['id']]);
        flash('ok', 'Приём ответов возобновлён.');
        break;

    case 'copy':
        $pdo = db();
        $pdo->beginTransaction();
        try {
            q(
                'INSERT INTO forms (user_id, title, description, type, status, duration_seconds, require_identity, identity_fields,
                 shuffle_questions, show_answers, grading_mode, pass_percent, scale_5, scale_4, scale_3, token, locked, created_at, updated_at)
                 VALUES (?, ?, ?, ?, "draft", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)',
                [
                    $user['id'],
                    mb_substr($form['title'] . ' — копия', 0, 190),
                    $form['description'],
                    $form['type'],
                    $form['duration_seconds'],
                    (int)($form['require_identity'] ?? 0),
                    $form['identity_fields'] ?? null,
                    (int)($form['shuffle_questions'] ?? 0),
                    (int)($form['show_answers'] ?? 0),
                    (string)($form['grading_mode'] ?? 'none'),
                    (int)($form['pass_percent'] ?? 60),
                    (int)($form['scale_5'] ?? 85),
                    (int)($form['scale_4'] ?? 70),
                    (int)($form['scale_3'] ?? 50),
                    random_token(8),
                    now(),
                    now(),
                ]
            );
            $newId = (int)$pdo->lastInsertId();

            $questions = load_questions((int)$form['id']);
            foreach ($questions as $position => $old) {
                q(
                    'INSERT INTO questions (form_id, kind, body, image_path, points, position) VALUES (?, ?, ?, ?, ?, ?)',
                    [$newId, $old['kind'], $old['body'], $old['image_path'] ?? null, $old['points'], $position]
                );
                $newQid = (int)$pdo->lastInsertId();

                $optionMap = [];
                foreach ($old['options'] as $optPosition => $o) {
                    q(
                        'INSERT INTO options (question_id, body, is_correct, position) VALUES (?, ?, ?, ?)',
                        [$newQid, $o['body'], $o['is_correct'], $optPosition]
                    );
                    $optionMap[(int)$o['id']] = (int)$pdo->lastInsertId();
                }

                foreach ($old['pairs'] as $pairPosition => $p) {
                    $mapped = $optionMap[(int)$p['correct_option_id']] ?? 0;
                    if ($mapped === 0) {
                        continue;
                    }
                    q(
                        'INSERT INTO matches (question_id, left_body, correct_option_id, position) VALUES (?, ?, ?, ?)',
                        [$newQid, $p['left_body'], $mapped, $pairPosition]
                    );
                }
            }

            $pdo->commit();
            flash('ok', 'Копия создана. Ответы прежней формы остались у неё.');
            redirect('/forms/' . $newId);
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Не удалось создать копию. Попробуйте ещё раз.');
            redirect('/forms/' . $form['id']);
        }

    case 'delete':
        q('DELETE FROM forms WHERE id = ? AND user_id = ?', [$form['id'], $user['id']]);
        flash('ok', 'Форма удалена вместе с вопросами и ответами.');
        redirect('/dashboard');

    default:
        redirect('/forms/' . $form['id']);
}

redirect('/forms/' . $form['id']);