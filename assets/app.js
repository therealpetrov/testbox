/**
 * testbox — общие сценарии: копирование ссылки и таймер.
 * Всё, что влияет на правду о результате, решает сервер.
 */

(function () {
    'use strict';

    function fallbackCopy(text, done) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
            done();
        } catch (err) {
            /* остаётся выделить вручную */
        }
        document.body.removeChild(ta);
    }

    function initCopy() {
        document.querySelectorAll('[data-copy]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var el = document.querySelector(btn.dataset.copy);
                if (!el) return;
                var text = el.textContent.trim();
                var done = function () {
                    var old = btn.textContent;
                    btn.textContent = 'Скопировано';
                    btn.setAttribute('data-done', '1');
                    setTimeout(function () {
                        btn.textContent = old;
                        btn.removeAttribute('data-done');
                    }, 1800);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done, function () {
                        fallbackCopy(text, done);
                    });
                } else {
                    fallbackCopy(text, done);
                }
            });
        });
    }

    function initTimer() {
        var timer = document.getElementById('timer');
        if (!timer) return;

        var valueEl = document.getElementById('timer-value');
        var form = document.getElementById('test-form');
        var submitBtn = document.getElementById('submit-btn');
        var expiredPanel = document.getElementById('expired-panel');
        var endsTs = parseInt(timer.dataset.endsTs, 10) || 0;
        var left = parseInt(timer.dataset.seconds, 10) || 0;
        // Если сервер не передал timestamp — считаем от текущего момента.
        var endsAt = endsTs > 0 ? endsTs * 1000 : Date.now() + left * 1000;
        var finished = false;

        function pad(n) {
            return n < 10 ? '0' + n : String(n);
        }

        function render(seconds) {
            var h = Math.floor(seconds / 3600);
            var m = Math.floor((seconds % 3600) / 60);
            var s = seconds % 60;
            valueEl.textContent = h > 0
                ? h + ':' + pad(m) + ':' + pad(s)
                : pad(m) + ':' + pad(s);
            if (seconds <= 60) {
                timer.classList.add('is-low');
            } else {
                timer.classList.remove('is-low');
            }
            timer.setAttribute('aria-label', 'Осталось ' + h + ' ч ' + m + ' мин ' + s + ' с');
        }

        function expire() {
            if (finished) return;
            finished = true;
            render(0);
            timer.classList.add('is-over');
            if (expiredPanel) expiredPanel.hidden = false;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Время вышло';
            }
            if (form) {
                form.querySelectorAll('input, select, button').forEach(function (el) {
                    if (el !== submitBtn) el.disabled = true;
                });
            }
        }

        render(left);

        if (left <= 0) {
            expire();
            return;
        }

        // Считаем по времени окончания с сервера, а не по числу тиков:
        // фоновая вкладка не «замораживает» отсчёт.
        var tick = setInterval(function () {
            left = Math.max(0, Math.round((endsAt - Date.now()) / 1000));
            if (left <= 0) {
                clearInterval(tick);
                expire();
                return;
            }
            render(left);
        }, 1000);

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                left = Math.max(0, Math.round((endsAt - Date.now()) / 1000));
                if (left <= 0) {
                    expire();
                } else {
                    render(left);
                }
            }
        });
    }

    function initResultsTable() {
        var table = document.getElementById('results-table');
        var search = document.getElementById('results-search');
        var sort = document.getElementById('results-sort');
        var empty = document.getElementById('results-empty');
        if (!table) return;

        var tbody = table.querySelector('tbody');
        if (!tbody) return;

        function apply() {
            var q = search ? search.value.trim().toLowerCase() : '';
            var mode = sort ? sort.value : 'newest';
            var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));

            rows.sort(function (a, b) {
                if (mode === 'oldest') {
                    return (parseInt(a.dataset.ts, 10) || 0) - (parseInt(b.dataset.ts, 10) || 0);
                }
                if (mode === 'score-desc') {
                    return (parseInt(b.dataset.score, 10) || 0) - (parseInt(a.dataset.score, 10) || 0);
                }
                if (mode === 'score-asc') {
                    return (parseInt(a.dataset.score, 10) || 0) - (parseInt(b.dataset.score, 10) || 0);
                }
                if (mode === 'name-asc') {
                    return (a.dataset.name || '').localeCompare(b.dataset.name || '', 'ru');
                }
                return (parseInt(b.dataset.ts, 10) || 0) - (parseInt(a.dataset.ts, 10) || 0);
            });

            var visible = 0;
            rows.forEach(function (tr) {
                var hay = tr.dataset.search || '';
                var show = !q || hay.indexOf(q) !== -1;
                tr.hidden = !show;
                if (show) visible++;
                tbody.appendChild(tr);
            });

            if (empty) empty.hidden = visible > 0;
        }

        if (search) search.addEventListener('input', apply);
        if (sort) sort.addEventListener('change', apply);
    }

    document.addEventListener('DOMContentLoaded', function () {
        initCopy();
        initTimer();
        initResultsTable();
    });
})();