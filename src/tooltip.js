(function () {
  'use strict';

  function initHeatmap(container) {
    if (container.dataset.hmInitialized === 'true') {
      return;
    }

    var scrollArea = container.querySelector('.heatmap-scroll');
    var svg = container.querySelector('.heatmap-svg');
    var tip = container.querySelector('.heatmap-tooltip');

    if (!scrollArea || !svg || !tip) {
      return;
    }

    var articles;

    try {
      articles = JSON.parse(container.dataset.articles || '{}');
    } catch (error) {
      return;
    }

    var labelLang = container.dataset.lang || 'en';

    container.dataset.hmInitialized = 'true';

    var hideTimer = null;
    var overCell = false;
    var overTip = false;
    var activeCell = null;

    // 将 Tooltip 移到 body 下，避免祖先容器裁切。
    document.body.appendChild(tip);

    /**
     * 同步热力图主题变量
     */
    function syncTooltipTheme() {
      var containerStyle = window.getComputedStyle(container);
      var svgStyle = window.getComputedStyle(svg);

      var variables = [
        '--hm-tooltip-bg',
        '--hm-tooltip-text',
        '--hm-tooltip-date',
        '--hm-tooltip-border'
      ];

      variables.forEach(function (name) {
        var value = containerStyle.getPropertyValue(name).trim();

        if (value) {
          tip.style.setProperty(name, value);
        }
      });

      var focusColor = svgStyle
        .getPropertyValue('--hm-focus')
        .trim();

      if (focusColor) {
        tip.style.setProperty('--hm-focus', focusColor);
      }
    }

    /**
     * 日期格式
     */
    function formatDate(value) {
      var parts = value.split('-');

      var year = parts[0];
      var month = parseInt(parts[1], 10);
      var day = parseInt(parts[2], 10);

      if (labelLang === 'zh') {
        return year + ' 年 ' + month + ' 月 ' + day + ' 日';
      }

      var date = new Date(
        Number(year),
        month - 1,
        day
      );

      return date.toLocaleDateString('en', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
      });
    }

    /**
     * HTML 转义
     */
    function escapeHtml(value) {
      return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    }

    /**
     * 获取日期方块
     */
    function getCell(target) {
      if (!target || typeof target.closest !== 'function') {
        return null;
      }

      var cell = target.closest('.hm-cell[data-date]');

      if (!cell || !svg.contains(cell)) {
        return null;
      }

      return cell;
    }

    /**
     * 隐藏 Tooltip
     */
    function hideTip() {
      tip.classList.remove('is-visible');
      tip.setAttribute('aria-hidden', 'true');

      activeCell = null;
    }

    /**
     * 判断焦点是否仍在 Tooltip 内
     */
    function hasTipFocus() {
      return tip.contains(document.activeElement);
    }

    /**
     * 尝试隐藏 Tooltip
     */
    function tryHide() {
      if (!overCell && !overTip && !hasTipFocus()) {
        hideTip();
      }
    }

    /**
     * 延迟隐藏
     */
    function scheduleHide() {
      clearTimeout(hideTimer);
      hideTimer = setTimeout(tryHide, 1000);
    }

    /**
     * Tooltip 定位
     *
     * 优先显示在鼠标右上方。
     * 右侧空间不足时切换到左上方；
     * 上方空间不足时切换到下方。
     */
    function moveTip(clientX, clientY) {
      var viewportWidth = document.documentElement.clientWidth
        || window.innerWidth;

      var viewportHeight = document.documentElement.clientHeight
        || window.innerHeight;

      var margin = 8;
      var offsetX = 2;
      var offsetY = 2;

      var tipWidth = tip.offsetWidth;
      var tipHeight = tip.offsetHeight;

      // 水平方向：优先显示在右侧。
      var left = clientX + offsetX;

      if (left + tipWidth > viewportWidth - margin) {
        left = clientX - tipWidth - offsetX;
      }

      // 垂直方向：优先显示在上方。
      var top = clientY - tipHeight - offsetY;

      if (top < margin) {
        top = clientY + offsetY;
      }

      // 视口边界保护。
      left = Math.max(
        margin,
        Math.min(
          left,
          viewportWidth - tipWidth - margin
        )
      );

      top = Math.max(
        margin,
        Math.min(
          top,
          viewportHeight - tipHeight - margin
        )
      );

      tip.style.left = left + 'px';
      tip.style.top = top + 'px';
    }

    /**
     * 根据日期方块中心定位 Tooltip
     */
    function moveTipToCell(cell) {
      var rect = cell.getBoundingClientRect();

      moveTip(
        rect.left + rect.width / 2,
        rect.top + rect.height / 2
      );
    }

    /**
     * 生成 Tooltip 内容并显示
     */
    function showTip(cell, clientX, clientY) {
      clearTimeout(hideTimer);

      if (!cell) {
        return;
      }

      var date = cell.dataset.date;
      var count = parseInt(cell.dataset.count, 10) || 0;
      var posts = articles[date] || [];

      if (count > 0 && !posts.length) {
        return;
      }

      // 日期与文章数量保持在同一行。
      var dateText = labelLang === 'zh'
        ? formatDate(date) + '，发布 ' + count + ' 篇文章'
        : formatDate(date) + ', ' + count
        + (count === 1 ? ' article' : ' articles')
        + ' published';

      var html = '<div class="hm-summary">'
        + escapeHtml(dateText)
        + '</div>';

      // 有文章时才显示文章列表。
      if (count > 0) {
        html += '<ul>';

        for (var i = 0; i < posts.length; i++) {
          html += '<li><a href="'
            + escapeHtml(posts[i].url)
            + '" target="_blank" rel="noopener">'
            + escapeHtml(posts[i].title)
            + '</a></li>';
        }

        html += '</ul>';
      }

      syncTooltipTheme();

      tip.innerHTML = html;

      tip.classList.add('is-visible');
      tip.setAttribute('aria-hidden', 'false');

      activeCell = cell;

      // 显示后读取实际尺寸并定位。
      moveTip(clientX, clientY);
    }

    /**
     * 根据日期方块中心显示 Tooltip
     */
    function showTipToCell(cell) {
      var rect = cell.getBoundingClientRect();

      showTip(
        cell,
        rect.left + rect.width / 2,
        rect.top + rect.height / 2
      );
    }

    /**
     * 鼠标进入日期方块
     */
    svg.addEventListener('pointerover', function (e) {
      var cell = getCell(e.target);

      if (!cell || cell.contains(e.relatedTarget)) {
        return;
      }

      clearTimeout(hideTimer);

      overCell = true;

      showTip(cell, e.clientX, e.clientY);
    });

    /**
     * 鼠标离开日期方块
     */
    svg.addEventListener('pointerout', function (e) {
      var cell = getCell(e.target);

      if (!cell) {
        return;
      }

      var nextCell = getCell(e.relatedTarget);

      if (nextCell === cell) {
        return;
      }

      if (nextCell) {
        overCell = true;
        showTip(nextCell, e.clientX, e.clientY);
        return;
      }

      overCell = false;
      scheduleHide();
    });

    /**
     * 鼠标离开 SVG
     */
    svg.addEventListener('pointerleave', function () {
      overCell = false;
      scheduleHide();
    });

    /**
     * 鼠标进入 Tooltip
     */
    tip.addEventListener('pointerenter', function () {
      overTip = true;
      clearTimeout(hideTimer);
    });

    /**
     * 鼠标离开 Tooltip
     */
    tip.addEventListener('pointerleave', function () {
      overTip = false;
      scheduleHide();
    });

    /**
     * 焦点进入 Tooltip
     */
    tip.addEventListener('focusin', function () {
      clearTimeout(hideTimer);
    });

    /**
     * 焦点离开 Tooltip
     */
    tip.addEventListener('focusout', function (e) {
      if (tip.contains(e.relatedTarget)) {
        return;
      }

      scheduleHide();
    });

    /**
     * 键盘聚焦日期方块
     */
    svg.addEventListener('focusin', function (e) {
      var cell = getCell(e.target);

      if (!cell || parseInt(cell.dataset.count, 10) <= 0) {
        return;
      }

      overCell = true;
      clearTimeout(hideTimer);

      showTipToCell(cell);
    });

    /**
     * 键盘焦点离开日期方块
     */
    svg.addEventListener('focusout', function (e) {
      var nextCell = getCell(e.relatedTarget);

      if (nextCell && parseInt(nextCell.dataset.count, 10) > 0) {
        overCell = true;
        clearTimeout(hideTimer);

        showTipToCell(nextCell);
        return;
      }

      overCell = false;
      scheduleHide();
    });

    /**
     * Escape 关闭 Tooltip
     */
    function handleKeydown(e) {
      if (e.key !== 'Escape') {
        return;
      }

      overCell = false;
      overTip = false;

      clearTimeout(hideTimer);

      hideTip();
    }

    /**
     * 日期方块键盘操作
     */
    svg.addEventListener('keydown', function (e) {
      var cell = getCell(e.target);

      if (!cell) {
        return;
      }

      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();

        if (parseInt(cell.dataset.count, 10) > 0) {
          showTipToCell(cell);
        }
      }

      handleKeydown(e);
    });

    /**
     * Tooltip 内的键盘操作
     */
    tip.addEventListener('keydown', handleKeydown);

    /**
     * 横向滚动时隐藏 Tooltip
     */
    scrollArea.addEventListener('scroll', function () {
      overCell = false;
      overTip = false;

      clearTimeout(hideTimer);
      hideTip();
    }, { passive: true });

    /**
     * 窗口尺寸变化时重新定位
     */
    window.addEventListener('resize', function () {
      if (!activeCell || !tip.classList.contains('is-visible')) {
        return;
      }

      moveTipToCell(activeCell);
    });

    /**
     * 页面滚动时重新定位
     */
    window.addEventListener('scroll', function () {
      if (!activeCell || !tip.classList.contains('is-visible')) {
        return;
      }

      moveTipToCell(activeCell);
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
