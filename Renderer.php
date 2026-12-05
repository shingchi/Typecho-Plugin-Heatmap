<?php

namespace TypechoPlugin\Heatmap;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * HTML 结构与资源标签渲染。
 */
class Renderer
{
    private const CELL_SIZE = 10;
    private const CELL_GAP = 3;
    private const LABEL_WIDTH = 28;
    private const WEEKDAY_GAP = 5;

    private static function escape($value): string
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    /**
     * 颜色等级从 0 开始：1 篇文章使用第 1 级颜色。
     * 等级上限由当前配色数组长度决定，兼容四级和五级配色。
     */
    private static function getColorLevel(int $count, int $colorCount): int
    {
        if ($count <= 0 || $colorCount <= 0) {
            return 0;
        }

        return min($count - 1, $colorCount - 1);
    }

    public static function renderMonths(array $monthLabels, int $weekCount): string
    {
        $html = '<div class="hm-months" aria-hidden="true">';

        for ($week = 0; $week < $weekCount; $week++) {
            $label = $monthLabels[$week] ?? '';
            $html .= '<span class="hm-month" style="grid-column:'
                . ($week + 1) . '">' . self::escape($label) . '</span>';
        }

        return $html . '</div>';
    }

    public static function renderWeekdays(string $labelLang): string
    {
        $labels = $labelLang === 'zh'
            ? [0 => '一', 2 => '三', 4 => '五', 6 => '日']
            : [0 => 'Mon', 2 => 'Wed', 4 => 'Fri', 6 => 'Sun'];

        $html = '<div class="hm-weekdays" aria-hidden="true">';

        for ($day = 0; $day < 7; $day++) {
            $html .= '<span class="hm-weekday">'
                . self::escape($labels[$day] ?? '')
                . '</span>';
        }

        return $html . '</div>';
    }

    public static function renderCells(
        array $weeks,
        array $counts,
        int $rangeStart,
        int $today,
        int $colorCount,
        string $labelLang
    ): string {
        $label = $labelLang === 'zh'
            ? '文章发布热力图'
            : 'Article publishing activity heatmap';

        $html = '<div class="hm-grid" role="group" aria-label="'
            . self::escape($label) . '">';

        foreach ($weeks as $weekIndex => $week) {
            foreach ($week as $dayIndex => $date) {
                $timestamp = $date->getTimestamp();
                $dateString = $date->format('Y-m-d');
                $position = ' style="--hm-week:' . ($weekIndex + 1)
                    . ';--hm-day:' . ($dayIndex + 1) . '"';

                if ($timestamp < $rangeStart || $timestamp > $today) {
                    $html .= '<span class="hm-cell hm-out"'
                        . $position . ' aria-hidden="true"></span>';
                    continue;
                }

                $count = (int)($counts[$dateString] ?? 0);
                $class = $count > 0
                    ? 'hm-level-' . self::getColorLevel($count, $colorCount)
                    : 'hm-empty';

                $ariaLabel = $labelLang === 'zh'
                    ? $dateString . '，发布 ' . $count . ' 篇文章'
                    : $dateString . ', ' . $count . ' articles published';

                $html .= '<span class="hm-cell ' . $class . '"'
                    . $position
                    . ' data-date="' . self::escape($dateString) . '"'
                    . ' data-count="' . $count . '"'
                    . ' aria-label="' . self::escape($ariaLabel) . '"'
                    . ' role="img"'
                    . ($count > 0 ? ' tabindex="0"' : '')
                    . '></span>';
            }
        }

        return $html . '</div>';
    }

    /**
     * 渲染底部统计与颜色图例。
     *
     * 文章总数、颜色等级和图例文字分别控制。
     * 三项全部关闭时不输出底部区域。
     */
    public static function renderLegend(
        array $colors,
        string $labelLang,
        string $totalLabel,
        bool $showTotal,
        bool $showColorScale,
        bool $showLegendLabels
    ): string {
        if (!$showTotal && !$showColorScale) {
            return '';
        }

        $less = $labelLang === 'zh' ? '少' : 'Less';
        $more = $labelLang === 'zh' ? '多' : 'More';

        $html = '<div class="hm-legend">';

        if ($showTotal && $totalLabel !== '') {
            $html .= '<span class="hm-total">'
                . self::escape($totalLabel) . '</span>';
        }

        if ($showColorScale) {
            $html .= '<div class="hm-legend-scale">';

            if ($showLegendLabels) {
                $html .= '<span class="hm-legend-label">'
                    . self::escape($less) . '</span>';
            }

            $html .= '<span class="hm-legend-cell hm-empty" aria-hidden="true"></span>';

            foreach ($colors as $index => $color) {
                $html .= '<span class="hm-legend-cell hm-level-' . $index
                    . '" aria-hidden="true"></span>';
            }

            if ($showLegendLabels) {
                $html .= '<span class="hm-legend-label">'
                    . self::escape($more) . '</span>';
            }

            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    public static function render(array $data): string
    {
        $settings = $data['settings'];
        $dateRange = $data['dateRange'];
        $stats = $data['stats'];
        $weeks = $data['weeks'];
        $monthLabels = $data['monthLabels'];

        $timeRange = (int)$settings['timeRange'];
        $colorScheme = (string)$settings['colorScheme'];
        $labelLang = (string)$settings['labelLang'];
        $colors = array_values($settings['colors'] ?? []);

        // 配色配置异常时使用默认配色，避免未定义索引。
        if ($colors === []) {
            $colors = Plugin::getPalettes()['green'] ?? [
                '#EFF0E9', '#D4DCCB', '#B4C2A8', '#91A584', '#6F896D',
            ];
        }

        // 读取后台显示选项，默认保持全部显示。
        $showMonths = (bool)($settings['showMonths'] ?? true);
        $showWeekdays = (bool)($settings['showWeekdays'] ?? true);

        $showTotal = (bool)($settings['showTotal'] ?? true);
        $showColorScale = (bool)($settings['showColorScale'] ?? true);
        $showLegendLabels = (bool)($settings['showLegendLabels'] ?? true);

        $colorCount = count($colors);
        $rangeStart = (int)$dateRange['rangeStart'];
        $todayTimestamp = $dateRange['today']->getTimestamp();
        $weekCount = count($weeks);

        // 根据显示选项动态生成布局。
        $layoutClasses = ['hm-layout'];

        if (!$showMonths) {
            $layoutClasses[] = 'hm-no-months';
        }

        if (!$showWeekdays) {
            $layoutClasses[] = 'hm-no-weekdays';
        }

        $layoutClass = implode(' ', $layoutClasses);

        $monthsHtml = $showMonths
            ? self::renderMonths($monthLabels, $weekCount)
            : '';

        $weekdaysHtml = $showWeekdays
            ? self::renderWeekdays($labelLang)
            : '';

        $cellsHtml = self::renderCells(
            $weeks,
            $stats['counts'],
            $rangeStart,
            $todayTimestamp,
            $colorCount,
            $labelLang
        );

        $totalLabel = Heatmap::getTotalLabel(
            $timeRange,
            $labelLang,
            (int)$stats['totalCount']
        );

        $legendHtml = self::renderLegend(
            $colors,
            $labelLang,
            $totalLabel,
            $showTotal,
            $showColorScale,
            $showLegendLabels
        );

        $uid = 'hm' . substr(md5(uniqid('', true)), 0, 8);
        $styleParts = ['--hm-weeks:' . $weekCount];

        foreach ($colors as $index => $color) {
            $styleParts[] = '--hm-level-' . $index . ':' . $color;
        }

        $styleParts[] = '--hm-focus:' . $colors[$colorCount - 1];
        $style = implode(';', $styleParts) . ';';

        $pluginUrl = rtrim(
            (string)\Widget\Options::alloc()->pluginUrl,
            '/'
        ) . '/Heatmap/assets/';

        $heatmapCss = $pluginUrl . 'heatmap.css?v='
            . self::assetVersion(__DIR__ . '/assets/heatmap.css');
        $tooltipCss = $pluginUrl . 'tooltip.css?v='
            . self::assetVersion(__DIR__ . '/assets/tooltip.css');
        $tooltipJs = $pluginUrl . 'tooltip.js?v='
            . self::assetVersion(__DIR__ . '/assets/tooltip.js');

        ob_start();
        ?>
<link rel="stylesheet" href="<?= self::escape($heatmapCss) ?>">
<link rel="stylesheet" href="<?= self::escape($tooltipCss) ?>">
<div
    class="heatmap"
    id="<?= self::escape($uid) ?>"
    style="<?= self::escape($style) ?>"
    data-scheme="<?= self::escape($colorScheme) ?>"
    data-lang="<?= self::escape($labelLang) ?>"
    data-articles="<?= self::escape(Heatmap::encodeJson($stats['articles'])) ?>"
>
    <div class="<?= self::escape($layoutClass) ?>">
        <?= $monthsHtml ?>
        <?= $weekdaysHtml ?>
        <?= $cellsHtml ?>
    </div>
    <?= $legendHtml ?>
    <?= Tooltip::render($uid, $labelLang) ?>
</div>
<script src="<?= self::escape($tooltipJs) ?>" defer></script>
<?php
        return ob_get_clean() ?: '';
    }

    private static function assetVersion(string $path): string
    {
        $mtime = @filemtime($path);

        return $mtime !== false ? (string)$mtime : '2.0.0';
    }
}
