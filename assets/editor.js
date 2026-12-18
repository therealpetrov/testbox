/**
 * testbox — редактор формы: добавление и удаление вопросов,
 * вариантов, шагов, значений и пар.
 *
 * Сервер всё равно валидирует структуру при сохранении;
 * клиент только помогает собрать POST-поля.
 */

(function () {
    'use strict';

    var editor = document.getElementById('editor');
    if (!editor) return;

    var questionsBox = document.getElementById('questions');
    var emptyHint = document.getElementById('empty-questions');

    function nextIndex(container, selector, pattern) {
        var max = -1;
        container.querySelectorAll(selector).forEach(function (el) {
            var name = el.getAttribute('name') || '';
            var m = name.match(pattern);
            if (m) {
                var n = parseInt(m[1], 10);
                if (n > max) max = n;
            }
        });
        return max + 1;
    }

    function nextQuestionIndex() {
        return nextIndex(questionsBox, '[name^="q["]', /^q\[(\d+)\]/);
    }

    function questionIndexFrom(el) {
        var fieldset = el.closest('.q-card');
        if (!fieldset) return null;
        var input = fieldset.querySelector('[name^="q["]');
        if (!input) return null;
        var m = input.getAttribute('name').match(/^q\[(\d+)\]/);
        return m ? m[1] : null;
    }

    function updateEmptyHint() {
        if (!emptyHint) return;
        var has = questionsBox.querySelector('.q-card');
        emptyHint.hidden = !!has;
    }

    function replacePlaceholders(node, map) {
        // Заменяем __QI__, __OI__, __RI__, __PI__ в атрибутах и тексте.
        var walker = document.createTreeWalker(node, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, null);
        var current = node;
        var nodes = [current];
        while ((current = walker.nextNode())) {
            nodes.push(current);
        }
        nodes.forEach(function (n) {
            if (n.nodeType === 1) {
                Array.prototype.slice.call(n.attributes).forEach(function (attr) {
                    var v = attr.value;
                    Object.keys(map).forEach(function (k) {
                        if (v.indexOf(k) !== -1) {
                            v = v.split(k).join(map[k]);
                        }
                    });
                    if (v !== attr.value) n.setAttribute(attr.name, v);
                });
            } else if (n.nodeType === 3) {
                var t = n.nodeValue;
                Object.keys(map).forEach(function (k) {
                    if (t.indexOf(k) !== -1) {
                        t = t.split(k).join(map[k]);
                    }
                });
                if (t !== n.nodeValue) n.nodeValue = t;
            }
        });
    }

    function cloneTemplate(id) {
        var tpl = document.getElementById(id);
        if (!tpl) return null;
        return tpl.content.firstElementChild.cloneNode(true);
    }

    // --- Добавление вопроса ------------------------------------------------

    editor.addEventListener('click', function (e) {
        var addQ = e.target.closest('[data-add-question]');
        if (addQ) {
            var kind = addQ.getAttribute('data-add-question');
            var tplId = 'tpl-question-' + kind;
            var node = cloneTemplate(tplId);
            if (!node) return;
            var qi = String(nextQuestionIndex());
            replacePlaceholders(node, { '__QI__': qi });
            questionsBox.appendChild(node);
            updateEmptyHint();
            var first = node.querySelector('input[type="text"], textarea');
            if (first) first.focus();
            return;
        }

        // --- Добавление варианта / шага -----------------------------------

        var addOpt = e.target.closest('[data-add-option]');
        if (addOpt) {
            var fieldset = addOpt.closest('.q-card');
            if (!fieldset) return;
            var kind = fieldset.getAttribute('data-kind');
            var list = fieldset.querySelector('[data-options]');
            if (!list) return;
            var qi = questionIndexFrom(fieldset);
            var oi = String(nextIndex(list, '[name*="[options]"]', /\[options\]\[(\d+)\]/));
            var tplId = kind === 'order'
                ? 'tpl-order-item'
                : (kind === 'multi' ? 'tpl-option-multi' : (kind === 'short' ? 'tpl-option-short' : 'tpl-option'));
            var row = cloneTemplate(tplId);
            if (!row) return;
            replacePlaceholders(row, { '__QI__': qi, '__OI__': oi });
            list.appendChild(row);
            if (kind === 'order') renumberOrder(fieldset);
            var inp = row.querySelector('input[type="text"]');
            if (inp) inp.focus();
            return;
        }

        // --- Добавление правого значения ----------------------------------

        var addRight = e.target.closest('[data-add-right]');
        if (addRight) {
            var fieldset = addRight.closest('.q-card');
            if (!fieldset) return;
            var list = fieldset.querySelector('[data-rights]');
            if (!list) return;
            var qi = questionIndexFrom(fieldset);
            var ri = String(nextIndex(list, '[name*="[rights]"]', /\[rights\]\[(\d+)\]/));
            var row = cloneTemplate('tpl-right');
            if (!row) return;
            replacePlaceholders(row, { '__QI__': qi, '__RI__': ri });
            list.appendChild(row);
            rebuildPairSelects(fieldset);
            var inp = row.querySelector('input[type="text"]');
            if (inp) inp.focus();
            return;
        }

        // --- Добавление пары ----------------------------------------------

        var addPair = e.target.closest('[data-add-pair]');
        if (addPair) {
            var fieldset = addPair.closest('.q-card');
            if (!fieldset) return;
            var list = fieldset.querySelector('[data-pairs]');
            if (!list) return;
            var qi = questionIndexFrom(fieldset);
            var pi = String(nextIndex(list, '[name*="[pairs]"]', /\[pairs\]\[(\d+)\]/));
            var row = cloneTemplate('tpl-pair');
            if (!row) return;
            replacePlaceholders(row, { '__QI__': qi, '__PI__': pi });
            list.appendChild(row);
            rebuildPairSelects(fieldset);
            var inp = row.querySelector('input[type="text"]');
            if (inp) inp.focus();
            return;
        }

        // --- Удаление строки (вариант / шаг / значение / пара) ------------

        var removeRow = e.target.closest('[data-remove-row]');
        if (removeRow) {
            var row = removeRow.closest('.opt-row, .pair-row');
            if (!row) return;
            var fieldset = row.closest('.q-card');
            var list = row.parentElement;
            row.remove();
            if (fieldset) {
                var kind = fieldset.getAttribute('data-kind');
                if (kind === 'order') renumberOrder(fieldset);
                if (kind === 'match') rebuildPairSelects(fieldset);
            }
            return;
        }

        // --- Перемещение вопроса вверх/вниз -------------------------------

        var moveQ = e.target.closest('[data-move-question]');
        if (moveQ) {
            var qCard = moveQ.closest('.q-card');
            if (!qCard) return;
            var dir = moveQ.getAttribute('data-move-question');
            if (dir === 'up' && qCard.previousElementSibling) {
                questionsBox.insertBefore(qCard, qCard.previousElementSibling);
            } else if (dir === 'down' && qCard.nextElementSibling) {
                questionsBox.insertBefore(qCard.nextElementSibling, qCard);
            }
            return;
        }

        // --- Дублирование вопроса -----------------------------------------

        var dupQ = e.target.closest('[data-duplicate-question]');
        if (dupQ) {
            var src = dupQ.closest('.q-card');
            if (!src) return;
            var oldQi = questionIndexFrom(src);
            var newQi = String(nextQuestionIndex());
            var clone = src.cloneNode(true);

            // Переносим актуальные значения value/checked/selected перед заменой имён
            var srcInputs = src.querySelectorAll('input, textarea, select');
            var cloneInputs = clone.querySelectorAll('input, textarea, select');
            srcInputs.forEach(function (el, idx) {
                var target = cloneInputs[idx];
                if (!target || el.type === 'file') return;
                if (el.type === 'checkbox' || el.type === 'radio') {
                    target.checked = el.checked;
                } else {
                    target.value = el.value;
                }
            });

            if (oldQi !== null) {
                var oldPrefix = 'q[' + oldQi + ']';
                var newPrefix = 'q[' + newQi + ']';
                clone.querySelectorAll('[name]').forEach(function (el) {
                    var name = el.getAttribute('name') || '';
                    if (name.indexOf(oldPrefix) === 0) {
                        el.setAttribute('name', newPrefix + name.slice(oldPrefix.length));
                    }
                    if (/\[id\]$/.test(name)) {
                        el.value = '0';
                    }
                });
                clone.querySelectorAll('[id]').forEach(function (el) {
                    if (el.id === 'qbody-' + oldQi) el.id = 'qbody-' + newQi;
                });
                clone.querySelectorAll('label[for]').forEach(function (el) {
                    if (el.getAttribute('for') === 'qbody-' + oldQi) el.setAttribute('for', 'qbody-' + newQi);
                });
            }

            questionsBox.insertBefore(clone, src.nextSibling);
            updateEmptyHint();
            var focusInp = clone.querySelector('input[type="text"]');
            if (focusInp) focusInp.focus();
            return;
        }

        // --- Удаление вопроса ---------------------------------------------

        var removeQ = e.target.closest('[data-remove-question]');
        if (removeQ) {
            var fs = removeQ.closest('.q-card');
            if (fs) fs.remove();
            updateEmptyHint();
            return;
        }

        // --- Удаление фото вопроса ----------------------------------------

        var removePhoto = e.target.closest('[data-photo-remove]');
        if (removePhoto) {
            var wrap = removePhoto.closest('[data-photo-wrap]');
            if (!wrap) return;
            var pInp = wrap.querySelector('[data-photo-input]');
            var pPrev = wrap.querySelector('[data-photo-preview]');
            var pImg = wrap.querySelector('[data-photo-img]');
            var pFile = wrap.querySelector('[data-photo-file]');
            var pLbl = wrap.querySelector('[data-photo-btn-label]');
            var pStat = wrap.querySelector('[data-photo-status]');
            if (pInp) pInp.value = '';
            if (pImg) pImg.removeAttribute('src');
            if (pPrev) pPrev.hidden = true;
            if (pFile) pFile.value = '';
            removePhoto.hidden = true;
            if (pLbl) pLbl.textContent = '+ Прикрепить фото';
            if (pStat) pStat.textContent = 'JPG, PNG, WebP, GIF до 4 МБ';
            return;
        }

        // --- Добавление поля участника ------------------------------------

        var addIdentity = e.target.closest('[data-add-identity-field]');
        if (addIdentity) {
            var idList = editor.querySelector('[data-identity-fields]');
            if (!idList) return;
            var idRow = cloneTemplate('tpl-identity-field');
            if (!idRow) return;
            idList.appendChild(idRow);
            var idInp = idRow.querySelector('input[type="text"]');
            if (idInp) idInp.focus();
            return;
        }
    });

    // Переключение режима оценивания (баллы / зачёт / 5-балльная шкала).
    var gradingMode = document.getElementById('grading-mode');
    var passBox = document.getElementById('pass-box');
    var scale5Box = document.getElementById('scale5-box');
    if (gradingMode) {
        gradingMode.addEventListener('change', function () {
            if (passBox) passBox.hidden = gradingMode.value !== 'pass';
            if (scale5Box) scale5Box.hidden = gradingMode.value !== 'scale5';
        });
    }

    // Переключение режима «Анонимно / С указанием данных».
    var requireIdentity = document.getElementById('require-identity');
    var identityBox = document.getElementById('identity-box');
    if (requireIdentity && identityBox) {
        requireIdentity.addEventListener('change', function () {
            var enabled = requireIdentity.value === '1';
            identityBox.hidden = !enabled;
            if (enabled) {
                var idList = identityBox.querySelector('[data-identity-fields]');
                if (idList && !idList.querySelector('.opt-row')) {
                    ['Имя', 'Фамилия', 'Класс'].forEach(function (label) {
                        var row = cloneTemplate('tpl-identity-field');
                        if (!row) return;
                        var inp = row.querySelector('input[type="text"]');
                        if (inp) inp.value = label;
                        idList.appendChild(row);
                    });
                }
            }
        });
    }

    // --- Перенумерация шагов order ----------------------------------------

    function renumberOrder(fieldset) {
        var list = fieldset.querySelector('[data-options]');
        if (!list) return;
        list.querySelectorAll('.opt-row').forEach(function (row, i) {
            var num = row.querySelector('[data-order-num]');
            if (num) num.textContent = String(i + 1);
        });
    }

    // --- Пересборка select в парах match ----------------------------------
    //
    // Значение select — индекс правой колонки (0..N-1), а не id опции.
    // При добавлении/удалении правой колонки индексы сдвигаются,
    // поэтому select во всех парах нужно перестроить, сохранив выбор
    // по возможности (по тексту выбранного значения).

    function rightKeyFromRow(row) {
        var inp = row.querySelector('[name*="[rights]"]');
        if (!inp) return null;
        var m = (inp.getAttribute('name') || '').match(/\[rights\]\[(\d+)\]/);
        return m ? m[1] : null;
    }

    function rebuildPairSelects(fieldset) {
        if (!fieldset || fieldset.getAttribute('data-kind') !== 'match') return;
        var rightsList = fieldset.querySelector('[data-rights]');
        var pairsList = fieldset.querySelector('[data-pairs]');
        if (!rightsList || !pairsList) return;

        var rights = [];
        rightsList.querySelectorAll('.opt-row').forEach(function (row, idx) {
            var inp = row.querySelector('input[type="text"]');
            var key = rightKeyFromRow(row);
            rights.push({
                key: key !== null ? key : String(idx),
                text: inp ? inp.value : ''
            });
        });

        pairsList.querySelectorAll('select').forEach(function (select) {
            var current = select.value;
            // Запоминаем выбранный текст на случай, если индекс не сохранился.
            var selectedText = '';
            if (current !== '' && select.options[select.selectedIndex]) {
                selectedText = select.options[select.selectedIndex].textContent;
            }

            // Чистим и наполняем заново.
            while (select.firstChild) select.removeChild(select.firstChild);

            var ph = document.createElement('option');
            ph.value = '';
            ph.textContent = '— выберите значение —';
            select.appendChild(ph);

            var matchedByKey = current !== '' && rights.some(function (r) { return r.key === current; });

            rights.forEach(function (item, idx) {
                var opt = document.createElement('option');
                opt.value = item.key;
                opt.textContent = item.text || ('Значение ' + (idx + 1));
                if (matchedByKey ? item.key === current : (selectedText && item.text === selectedText)) {
                    opt.selected = true;
                }
                select.appendChild(opt);
            });
        });
    }

    // При вводе в правую колонку — обновлять текст в select парах.
    editor.addEventListener('input', function (e) {
        var inp = e.target;
        if (!inp.matches || !inp.matches('[data-rights] input[type="text"]')) return;
        var fieldset = inp.closest('.q-card');
        if (!fieldset) return;
        var row = inp.closest('.opt-row');
        var rightsList = fieldset.querySelector('[data-rights]');
        var idx = Array.prototype.indexOf.call(rightsList.querySelectorAll('.opt-row'), row);
        var key = rightKeyFromRow(row);
        if (key === null) key = String(idx);
        var pairsList = fieldset.querySelector('[data-pairs]');
        if (!pairsList) return;
        pairsList.querySelectorAll('select').forEach(function (select) {
            var opt = select.querySelector('option[value="' + key + '"]');
            if (opt) opt.textContent = inp.value || ('Значение ' + (idx + 1));
        });
    });

    // --- Загрузка фото вопроса --------------------------------------------

    editor.addEventListener('change', function (e) {
        var fileInp = e.target;
        if (!fileInp.matches || !fileInp.matches('[data-photo-file]')) return;
        var file = fileInp.files && fileInp.files[0];
        if (!file) return;

        var wrap = fileInp.closest('[data-photo-wrap]');
        if (!wrap) return;
        var pInp = wrap.querySelector('[data-photo-input]');
        var pPrev = wrap.querySelector('[data-photo-preview]');
        var pImg = wrap.querySelector('[data-photo-img]');
        var pRem = wrap.querySelector('[data-photo-remove]');
        var pLbl = wrap.querySelector('[data-photo-btn-label]');
        var pStat = wrap.querySelector('[data-photo-status]');
        var csrfInp = editor.querySelector('input[name="csrf"]');
        var uploadUrl = editor.dataset.upload;
        if (!uploadUrl) return;

        if (file.size > 4 * 1024 * 1024) {
            if (pStat) pStat.textContent = 'Файл больше 4 МБ. Выберите фото поменьше.';
            fileInp.value = '';
            return;
        }

        var fd = new FormData();
        fd.append('csrf', csrfInp ? csrfInp.value : '');
        fd.append('image', file);

        if (pStat) pStat.textContent = 'Загружаем фото…';
        fileInp.disabled = true;

        fetch(uploadUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: fd
        })
            .then(function (r) {
                return r.json().then(function (data) {
                    return { status: r.status, data: data };
                });
            })
            .then(function (res) {
                if (!res.data || !res.data.ok || !res.data.path) {
                    if (pStat) pStat.textContent = (res.data && res.data.error) || 'Не удалось загрузить фото.';
                    return;
                }
                if (pInp) pInp.value = res.data.path;
                if (pImg) pImg.src = res.data.url || res.data.path;
                if (pPrev) pPrev.hidden = false;
                if (pRem) pRem.hidden = false;
                if (pLbl) pLbl.textContent = 'Заменить фото';
                if (pStat) pStat.textContent = 'Фото прикреплено (не забудьте сохранить форму).';
            })
            .catch(function () {
                if (pStat) pStat.textContent = 'Ошибка сети при загрузке фото.';
            })
            .finally(function () {
                fileInp.disabled = false;
                fileInp.value = '';
            });
    });

    // --- Генерация вопросов из текста через ИИ (Groq) ---------------------

    function appendGeneratedQuestion(item) {
        var kind = item.kind || 'single';
        var node = cloneTemplate('tpl-question-' + kind);
        if (!node) return false;

        var qi = String(nextQuestionIndex());
        replacePlaceholders(node, { '__QI__': qi });

        var bodyInp = node.querySelector('[name="q[' + qi + '][body]"]');
        if (bodyInp) bodyInp.value = item.body || '';

        var pointsInp = node.querySelector('[name="q[' + qi + '][points]"]');
        if (pointsInp && typeof item.points !== 'undefined') pointsInp.value = String(item.points);

        if (kind === 'single' || kind === 'multi' || kind === 'order' || kind === 'short') {
            var optList = node.querySelector('[data-options]');
            var tplId = kind === 'order'
                ? 'tpl-order-item'
                : (kind === 'multi' ? 'tpl-option-multi' : (kind === 'short' ? 'tpl-option-short' : 'tpl-option'));
            (item.options || []).forEach(function (opt, oi) {
                var row = cloneTemplate(tplId);
                if (!row || !optList) return;
                replacePlaceholders(row, { '__QI__': qi, '__OI__': String(oi) });
                var txt = row.querySelector('input[type="text"]');
                if (txt) txt.value = opt.body || '';
                var mark = row.querySelector('input[type="radio"], input[type="checkbox"]');
                if (mark) mark.checked = !!opt.is_correct;
                optList.appendChild(row);
            });
            if (kind === 'order') renumberOrder(node);
        } else if (kind === 'match') {
            var rightsList = node.querySelector('[data-rights]');
            var pairsList = node.querySelector('[data-pairs]');
            var pairs = item.pairs || [];
            pairs.forEach(function (pair, idx) {
                if (rightsList) {
                    var rRow = cloneTemplate('tpl-right');
                    if (rRow) {
                        replacePlaceholders(rRow, { '__QI__': qi, '__RI__': String(idx) });
                        var rInp = rRow.querySelector('input[type="text"]');
                        if (rInp) rInp.value = pair.right || '';
                        rightsList.appendChild(rRow);
                    }
                }
                if (pairsList) {
                    var pRow = cloneTemplate('tpl-pair');
                    if (pRow) {
                        replacePlaceholders(pRow, { '__QI__': qi, '__PI__': String(idx) });
                        var pInp = pRow.querySelector('input[type="text"]');
                        if (pInp) pInp.value = pair.left || '';
                        pairsList.appendChild(pRow);
                    }
                }
            });
            rebuildPairSelects(node);
            if (pairsList) {
                pairsList.querySelectorAll('select').forEach(function (sel, idx) {
                    sel.value = String(idx);
                });
            }
        }

        questionsBox.appendChild(node);
        return true;
    }

    var aiPanel = document.getElementById('ai-panel');
    var aiBtn = document.getElementById('ai-generate-btn');
    if (aiPanel && aiBtn) {
        var aiText = document.getElementById('ai-text');
        var aiCount = document.getElementById('ai-count');
        var aiErr = document.getElementById('ai-error');
        var aiErrText = document.getElementById('ai-error-text');
        var aiOk = document.getElementById('ai-ok');
        var aiOkText = document.getElementById('ai-ok-text');

        aiBtn.addEventListener('click', function () {
            if (aiBtn.disabled) return;
            if (aiErr) aiErr.hidden = true;
            if (aiOk) aiOk.hidden = true;

            var text = aiText ? aiText.value.trim() : '';
            if (text.length < 30) {
                if (aiErr && aiErrText) {
                    aiErrText.textContent = 'Вставьте текст подлиннее (хотя бы пару предложений).';
                    aiErr.hidden = false;
                }
                return;
            }

            var kinds = [];
            aiPanel.querySelectorAll('[data-ai-kind]:checked').forEach(function (cb) {
                kinds.push(cb.value);
            });
            var csrfInp = editor.querySelector('input[name="csrf"]');
            var typeSel = document.getElementById('type');
            var formType = typeSel ? typeSel.value : (editor.dataset.type || 'test');

            aiBtn.disabled = true;
            var oldText = aiBtn.textContent;
            aiBtn.textContent = 'Генерируем…';

            fetch(aiPanel.dataset.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    csrf: csrfInp ? csrfInp.value : '',
                    text: text,
                    count: aiCount ? parseInt(aiCount.value, 10) : 5,
                    kinds: kinds,
                    type: formType
                })
            })
                .then(function (r) {
                    return r.json().then(function (data) {
                        return { status: r.status, data: data };
                    });
                })
                .then(function (res) {
                    if (!res.data || !res.data.ok || !Array.isArray(res.data.questions)) {
                        var msg = (res.data && res.data.error) || 'Не удалось сгенерировать вопросы.';
                        if (aiErr && aiErrText) {
                            aiErrText.textContent = msg;
                            aiErr.hidden = false;
                        }
                        return;
                    }
                    var added = 0;
                    res.data.questions.forEach(function (q) {
                        if (appendGeneratedQuestion(q)) added++;
                    });
                    updateEmptyHint();
                    if (aiOk && aiOkText) {
                        aiOkText.textContent = 'Добавлено вопросов: ' + added + '. Проверьте их ниже и нажмите «Сохранить».';
                        aiOk.hidden = false;
                    }
                })
                .catch(function () {
                    if (aiErr && aiErrText) {
                        aiErrText.textContent = 'Ошибка сети при обращении к серверу.';
                        aiErr.hidden = false;
                    }
                })
                .finally(function () {
                    aiBtn.disabled = false;
                    aiBtn.textContent = oldText;
                });
        });
    }

    // Инициализация: скрыть подсказку, если вопросы уже есть.
    updateEmptyHint();
})();