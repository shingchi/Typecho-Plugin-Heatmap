
(function () {
    'use strict';

    function initHeatmap(container) {
        if (container.dataset.hmInitialized === 'true') return;

        var grid = container.querySelector('.hm-grid');
        var tip = container.querySelector('.heatmap-tooltip');
        if (!grid || !tip) return;

        var articles;
        try {
            articles = JSON.parse(container.dataset.articles || '{}');
        } catch (error) {
            return;
        }

        var labelLang = container.dataset.lang || 'en';
        container.dataset.hmInitialized = 'true';

        // 将 Tooltip 移到 body，避免被主题容器裁剪；同步容器主题变量。
        var containerStyle = window.getComputedStyle(container);
        [
            '--hm-tooltip-bg', '--hm-tooltip-text', '--hm-tooltip-date',
            '--hm-tooltip-border', '--hm-focus'
        ].forEach(function (name) {
            var value = containerStyle.getPropertyValue(name);
            if (value) tip.style.setProperty(name, value);
        });

        if (tip.parentNode !== document.body) {
            document.body.appendChild(tip);
        }

        var hideTimer = null;
        var overCell = false;
        var overTip = false;
        var activeCell = null;

        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function formatDate(value) {
            var parts = value.split('-');
            var year = Number(parts[0]);
            var month = Number(parts[1]);
            var day = Number(parts[2]);

            if (labelLang === 'zh') {
                return year + ' 年 ' + month + ' 月 ' + day + ' 日';
            }

            return new Date(year, month - 1, day).toLocaleDateString('en', {
                year: 'numeric',
                month: 'short',
                day: 'numeric'
            });
        }

        function getCell(target) {
            if (!target || typeof target.closest !== 'function') return null;

            var cell = target.closest('.hm-cell[data-date]');
            return cell && grid.contains(cell) ? cell : null;
        }

        function hasTipFocus() {
            return tip.contains(document.activeElement);
        }

        function hideTip() {
            tip.classList.remove('is-visible');
            tip.setAttribute('aria-hidden', 'true');
            activeCell = null;
        }

        function tryHide() {
            if (!overCell && !overTip && !hasTipFocus()) hideTip();
        }

        function scheduleHide() {
            clearTimeout(hideTimer);
            hideTimer = setTimeout(tryHide, 500);
        }

        function positionTip(cell) {
            var rect = cell.getBoundingClientRect();
            var tipRect = tip.getBoundingClientRect();

            var gap = 2;
            var edge = 8;

            // 默认显示在方块右上方。
            var left = rect.right + gap;
            var top = rect.top - tipRect.height - gap;

            // 右侧空间不足时，切换到方块左上方。
            if (left + tipRect.width > window.innerWidth - edge) {
                left = rect.left - tipRect.width - gap;
            }

            // 左侧空间不足时，限制在视口范围内。
            left = Math.max(
                edge,
                Math.min(left, window.innerWidth - tipRect.width - edge)
            );

            // 上方空间不足时，切换到方块下方。
            if (top < edge) {
                top = rect.bottom + gap;
            }

            // 下方空间也不足时，限制在视口范围内。
            top = Math.max(
                edge,
                Math.min(top, window.innerHeight - tipRect.height - edge)
            );

            tip.style.left = Math.round(left) + 'px';
            tip.style.top = Math.round(top) + 'px';
        }

        function showTip(cell) {
            if (!cell) return;

            clearTimeout(hideTimer);

            var date = cell.dataset.date;
            var count = Number(cell.dataset.count || 0);
            var posts = articles[date] || [];

            var summary = labelLang === 'zh'
                ? '发布 ' + count + ' 篇文章'
                : count + (count === 1
                    ? ' article published'
                    : ' articles published');

            var html = '<div class="hm-summary">'
                + escapeHtml(formatDate(date)) + '，' + escapeHtml(summary)
                + '</div>';

            if (labelLang !== 'zh') {
                html = '<div class="hm-summary">'
                    + escapeHtml(formatDate(date)) + ' · '
                    + escapeHtml(summary)
                    + '</div>';
            }

            if (posts.length) {
                html += '<ul>';

                posts.forEach(function (post) {
                    var href = escapeHtml(post.url || '#');

                    html += '<li><a href="' + href
                        + '" target="_blank" rel="noopener">'
                        + escapeHtml(post.title || '')
                        + '</a></li>';
                });

                html += '</ul>';
            }

            tip.innerHTML = html;
            tip.classList.add('is-visible');
            tip.setAttribute('aria-hidden', 'false');

            activeCell = cell;
            positionTip(cell);
        }

        grid.addEventListener('pointerover', function (event) {
            var cell = getCell(event.target);

            if (!cell || cell.contains(event.relatedTarget)) return;

            overCell = true;
            showTip(cell);
        });

        grid.addEventListener('pointerout', function (event) {
            var cell = getCell(event.target);

            if (!cell || cell.contains(event.relatedTarget)) return;

            var nextCell = getCell(event.relatedTarget);

            if (nextCell) {
                overCell = true;
                showTip(nextCell);
                return;
            }

            overCell = false;
            scheduleHide();
        });

        grid.addEventListener('pointerleave', function () {
            overCell = false;
            scheduleHide();
        });

        tip.addEventListener('pointerenter', function () {
            overTip = true;
            clearTimeout(hideTimer);
        });

        tip.addEventListener('pointerleave', function () {
            overTip = false;
            scheduleHide();
        });

        tip.addEventListener('focusin', function () {
            clearTimeout(hideTimer);
        });

        tip.addEventListener('focusout', function (event) {
            if (tip.contains(event.relatedTarget)) return;
            scheduleHide();
        });

        grid.addEventListener('focusin', function (event) {
            var cell = getCell(event.target);

            if (!cell) return;

            overCell = true;
            showTip(cell);
        });

        grid.addEventListener('focusout', function (event) {
            var nextCell = getCell(event.relatedTarget);

            if (nextCell) {
                overCell = true;
                showTip(nextCell);
                return;
            }

            overCell = false;
            scheduleHide();
        });

        grid.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                overCell = false;
                overTip = false;
                clearTimeout(hideTimer);
                hideTip();
            }
        });

        tip.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                overCell = false;
                overTip = false;
                clearTimeout(hideTimer);
                hideTip();
            }
        });

        window.addEventListener('resize', function () {
            if (activeCell && tip.classList.contains('is-visible')) {
                positionTip(activeCell);
            }
        });

        window.addEventListener('scroll', function () {
            if (activeCell && tip.classList.contains('is-visible')) {
                positionTip(activeCell);
            }
        }, true);
    }

    function initAll() {
        document.querySelectorAll('.heatmap').forEach(initHeatmap);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
