/**
 * testbox — прохождение: порядок шагов и отправка ответов.
 * Клиент только собирает данные; проверяет и оценивает сервер.
 */

(function () {
    'use strict';

    function initOrder() {
        document.querySelectorAll('[data-order]').forEach(function (list) {
            function renumber() {
                var items = list.querySelectorAll('.order-item');
                items.forEach(function (item, i) {
                    var num = item.querySelector('.order-item__num');
                    if (num) num.textContent = String(i + 1);
                    var up = item.querySelector('[data-move="up"]');
                    var down = item.querySelector('[data-move="down"]');
                    if (up) up.disabled = i === 0;
                    if (down) down.disabled = i === items.length - 1;
                });
            }

            list.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-move]');
                if (!btn) return;
                var item = btn.closest('.order-item');
                if (!item) return;
                var moved = false;
                if (btn.dataset.move === 'up' && item.previousElementSibling) {
                    list.insertBefore(item, item.previousElementSibling);
                    moved = true;
                } else if (btn.dataset.move === 'down' && item.nextElementSibling) {
                    list.insertBefore(item.nextElementSibling, item);
                    moved = true;
                }
                if (moved) {
                    renumber();
                    var again = item.querySelector('[data-move="' + btn.dataset.move + '"]');
                    if (again && !again.disabled) {
                        again.focus();
                    } else {
                        var grip = item.querySelector('.order-item__grip');
                        if (grip) grip.focus();
                    }
                }
            });

            var dragging = null;

            list.addEventListener('dragstart', function (e) {
                var item = e.target.closest('.order-item');
                if (!item) return;
                dragging = item;
                item.classList.add('is-dragging');
                if (e.dataTransfer) {
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', item.dataset.id || '');
                }
            });

            list.addEventListener('dragend', function () {
                if (dragging) dragging.classList.remove('is-dragging');
                dragging = null;
                renumber();
            });

            list.addEventListener('dragover', function (e) {
                e.preventDefault();
                if (!dragging) return;
                var after = null;
                list.querySelectorAll('.order-item:not(.is-dragging)').forEach(function (item) {
                    var box = item.getBoundingClientRect();
                    if (e.clientY > box.top + box.height / 2) after = item;
                });
                if (after) {
                    list.insertBefore(dragging, after.nextSibling);
                } else {
                    list.insertBefore(dragging, list.firstChild);
                }
            });

            renumber();
        });
    }

    function collectAnswers(form) {
        var answers = [];
        form.querySelectorAll('[data-question-id]').forEach(function (block) {
            var qid = parseInt(block.dataset.questionId, 10);
            var kind = block.dataset.kind;
            var value = null;

            if (kind === 'single') {
                var checked = block.querySelector('input[type="radio"]:checked');
                value = checked ? { option_id: parseInt(checked.value, 10) } : null;
            } else if (kind === 'multi') {
                var ids = [];
                block.querySelectorAll('input[type="checkbox"]:checked').forEach(function (cb) {
                    ids.push(parseInt(cb.value, 10));
                });
                value = { option_ids: ids };
            } else if (kind === 'short') {
                var shortInp = block.querySelector('.short-answer-input');
                value = { text: shortInp ? shortInp.value : '' };
            } else if (kind === 'order') {
                var order = [];
                block.querySelectorAll('.order-item').forEach(function (item) {
                    order.push(parseInt(item.dataset.id, 10));
                });
                value = { order: order };
            } else if (kind === 'match') {
                var pairs = [];
                block.querySelectorAll('.match-row__select').forEach(function (select) {
                    if (select.value) {
                        pairs.push({
                            left_id: parseInt(select.dataset.leftId, 10),
                            right_id: parseInt(select.value, 10)
                        });
                    }
                });
                value = { pairs: pairs };
            }

            answers.push({ question_id: qid, value: value });
        });
        return answers;
    }

    function collectIdentity(form) {
        var identity = {};
        form.querySelectorAll('[data-identity-input]').forEach(function (inp) {
            identity[inp.dataset.identityIndex || '0'] = inp.value;
        });
        return identity;
    }

    function validateLocally(form) {
        var firstProblem = null;

        var idBlock = form.querySelector('[data-identity-block]');
        if (idBlock) {
            idBlock.classList.remove('has-error');
            delete idBlock.dataset.error;
            var inputs = idBlock.querySelectorAll('[data-identity-input]');
            for (var i = 0; i < inputs.length; i++) {
                if (!inputs[i].value.trim()) {
                    idBlock.classList.add('has-error');
                    idBlock.dataset.error = 'Заполните все поля участника.';
                    firstProblem = idBlock;
                    break;
                }
            }
        }

        form.querySelectorAll('[data-question-id]').forEach(function (block) {
            block.classList.remove('has-error');
            delete block.dataset.error;
            var kind = block.dataset.kind;
            var ok = true;

            if (kind === 'single') {
                ok = !!block.querySelector('input[type="radio"]:checked');
                if (!ok) block.dataset.error = 'Выберите один вариант ответа.';
            } else if (kind === 'multi') {
                ok = block.querySelectorAll('input[type="checkbox"]:checked').length > 0;
                if (!ok) block.dataset.error = 'Выберите хотя бы один вариант ответа.';
            } else if (kind === 'short') {
                var shortInp = block.querySelector('.short-answer-input');
                ok = !!(shortInp && shortInp.value.trim() !== '');
                if (!ok) block.dataset.error = 'Введите ответ.';
            } else if (kind === 'match') {
                var selects = Array.prototype.slice.call(block.querySelectorAll('.match-row__select'));
                var chosen = selects.filter(function (s) { return s.value; }).map(function (s) { return s.value; });
                ok = chosen.length === selects.length;
                if (ok && new Set(chosen).size !== chosen.length) {
                    ok = false;
                    block.dataset.error = 'Одно значение выбрано дважды. У каждой левой части должно быть своё.';
                }
                if (!ok && !block.dataset.error) {
                    block.dataset.error = 'Выберите значение для каждой левой части.';
                }
            }

            if (!ok) {
                block.classList.add('has-error');
                if (!firstProblem) firstProblem = block;
            }
        });

        return firstProblem;
    }

    function showError(text) {
        var box = document.getElementById('form-error');
        var textEl = document.getElementById('form-error-text');
        if (box && textEl) {
            textEl.textContent = text;
            box.hidden = false;
            box.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function markExpired() {
        var panel = document.getElementById('expired-panel');
        if (panel) panel.hidden = false;
        var timer = document.getElementById('timer');
        if (timer) timer.classList.add('is-over');
        var btn = document.getElementById('submit-btn');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Время вышло';
        }
    }

    function initSubmit() {
        var form = document.getElementById('test-form') || document.getElementById('poll-form');
        if (!form) return;

        var btn = document.getElementById('submit-btn');
        var isPoll = form.id === 'poll-form';

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (btn && btn.disabled) return;

            var problem = validateLocally(form);
            if (problem) {
                showError(problem.dataset.error || 'Заполните все вопросы.');
                problem.scrollIntoView({ behavior: 'smooth', block: 'center' });
                var field = problem.querySelector('input[type="text"], input[type="radio"], select, button');
                if (field) field.focus({ preventScroll: true });
                return;
            }

            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Отправляем…';
            }

            fetch(form.dataset.submit, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ answers: collectAnswers(form), identity: collectIdentity(form) })
            })
                .then(function (r) {
                    return r.json().then(function (data) {
                        return { status: r.status, data: data };
                    });
                })
                .then(function (res) {
                    if (res.data && res.data.ok && res.data.redirect) {
                        window.location.href = res.data.redirect;
                        return;
                    }
                    var text = (res.data && res.data.error) || 'Сервер не принял ответ. Попробуйте ещё раз.';
                    var expired = res.status === 410 || /время вышло/i.test(text);
                    if (expired) {
                        markExpired();
                    } else {
                        if (btn) {
                            btn.disabled = false;
                            btn.textContent = isPoll ? 'Отправить ответы' : 'Отправить ответы';
                        }
                        showError(text);
                    }
                })
                .catch(function () {
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = 'Отправить ответы';
                    }
                    showError('Нет связи с сервером. Проверьте интернет и отправьте снова.');
                });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initOrder();
        initSubmit();
    });
})();