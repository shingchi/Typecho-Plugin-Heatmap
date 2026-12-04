<?php

namespace TypechoPlugin\Heatmap;

use Typecho\Db;
use Typecho\Date;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Radio;
use Typecho\Widget\Helper\Form\Element\Text;
use Widget\Base\Contents;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 文章发布热力图
 *
 * @package  Heatmap
 * @author   shingchi
 * @version  2.0.0
 * @link     https://github.com/shingchi/Typecho-Plugin-Heatmap
 */
class Plugin implements PluginInterface
{
    /**
     * 莫兰迪低饱和配色方案
     */
    private static $palettes = [
        'green' => [
            '#EFF0E9',
            '#D4DCCB',
            '#B4C2A8',
            '#91A584',
            '#6F896D',
        ],
        'blue' => [
            '#EEF0F1',
            '#D0D9DE',
            '#AEBFC9',
            '#879EAC',
            '#657F90',
        ],
        'purple' => [
            '#F0EDF0',
            '#DCD1D9',
            '#C5B3C1',
            '#A58FA3',
            '#806B7D',
        ],
        'orange' => [
            '#F1EEE8',
            '#E0D4C5',
            '#CBB9A3',
            '#B39A7E',
            '#92785F',
        ],
    ];

    /**
     * 每日最大颜色深度
     */
    private const MAX_DAILY_COUNT = 4;

    /**
     * 最小统计天数
     */
    private const MIN_TIME_RANGE = 1;

    /**
     * 最大统计天数
     */
    private const MAX_TIME_RANGE = 1095;

    /**
     * SVG 布局常量
     */
    private const CELL_SIZE = 10;
    private const CELL_GAP = 3;
    private const LABEL_WIDTH = 28;
    private const WEEKDAY_GAP = 5;
    private const MONTH_LABEL_Y = 10;
    private const TOP_OFFSET = 20;
    private const LEGEND_HEIGHT = 24;

    /**
     * SVG 内部留白
     */
    private const SVG_PADDING_X = 8;
    private const SVG_PADDING_Y = 6;

    public static function activate(): void
    {
    }

    public static function deactivate(): void
    {
    }

    /**
     * 插件配置
     */
    public static function config(Form $form): void
    {
        $timeRange = new Text(
            'timeRange',
            null,
            364,
            '统计时间范围',
            '设置热力图统计天数，默认最近一年（365 天），半年为 182 天。'
        );

        $form->addInput($timeRange);

        $colorScheme = new Radio(
            'colorScheme',
            [
                'green' => '鼠尾草绿 ' . self::getPaletteHtml(self::$palettes['green']),
                'blue' => '雾霾蓝 ' . self::getPaletteHtml(self::$palettes['blue']),
                'purple' => '灰调藕紫 ' . self::getPaletteHtml(self::$palettes['purple']),
                'orange' => '陶土棕 ' . self::getPaletteHtml(self::$palettes['orange']),
            ],
            'green',
            '配色方案',
            '选择热力图的配色方案'
        );

        $form->addInput($colorScheme);

        $labelLang = new Radio(
            'labelLang',
            [
                'en' => '英文 (Jan / Mon)',
                'zh' => '中文 (一月 / 一)',
            ],
            'en',
            '标签语言',
            '月份与星期标签的显示语言'
        );

        $form->addInput($labelLang);
    }

    /**
     * 配色预览
     */
    private static function getPaletteHtml(array $colors): string
    {
        $html = '';

        foreach ($colors as $color) {
            $html .= '<span style="display:inline-block;width:10px;height:10px;margin-right:0;background:'
                . $color . ';"></span>';
        }

        return $html;
    }

    public static function personalConfig(Form $form): void
    {
    }

    /**
     * 对外输出入口
     *
     * 模板调用：
     * \TypechoPlugin\Heatmap\Plugin::output();
     */
    public static function output(
        ?int $timeRange = null,
        ?string $colorScheme = null,
        ?string $labelLang = null
    ): void {
        echo self::render($timeRange, $colorScheme, $labelLang);
    }

    /**
     * 获取统计配置
     */
    private static function getSettings(
        ?int $timeRange,
        ?string $colorScheme,
        ?string $labelLang
    ): array {
        $options = Options::alloc()->plugin('Heatmap');

        $timeRange = $timeRange ?? (int)($options->timeRange ?? 364);
        $colorScheme = $colorScheme ?? ($options->colorScheme ?? 'green');
        $labelLang = $labelLang ?? ($options->labelLang ?? 'en');

        $timeRange = max(
            self::MIN_TIME_RANGE,
            min(self::MAX_TIME_RANGE, $timeRange)
        );

        if (!isset(self::$palettes[$colorScheme])) {
            $colorScheme = 'green';
        }

        if (!in_array($labelLang, ['zh', 'en'], true)) {
            $labelLang = 'en';
        }

        return [
            'timeRange' => $timeRange,
            'colorScheme' => $colorScheme,
            'labelLang' => $labelLang,
            'colors' => self::$palettes[$colorScheme],
        ];
    }

    /**
     * 获取日期范围
     *
     * 使用自然日计算，避免固定 86400 秒带来的夏令时问题。
     */
    private static function getDateRange(int $timeRange): array
    {
        $timezone = new \DateTimeZone(date_default_timezone_get());

        // 保留 Typecho 的时区修正逻辑
        $timestamp = Date::time()
            + (Date::$timezoneOffset - Date::$serverTimezoneOffset);

        $today = (new \DateTimeImmutable('@' . $timestamp))
            ->setTimezone($timezone)
            ->setTime(0, 0, 0);

        $start = $today->modify("-{$timeRange} days");

        $end = $today->modify('+1 day')->getTimestamp() - 1;

        return [
            'timezone' => $timezone,
            'today' => $today,
            'rangeStart' => $start->getTimestamp(),
            'rangeEnd' => $end,
        ];
    }

    /**
     * 获取统计文章
     *
     * Contents::push() 用于处理 Typecho 文章路由及 permalink。
     */
    private static function getPosts(int $rangeStart, int $rangeEnd): array
    {
        $db = Db::get();

        $posts = Contents::alloc();

        $query = $db->select()
            ->from('table.contents')
            ->where('type = ?', 'post')
            ->where('status = ?', 'publish')
            ->where('created >= ?', $rangeStart)
            ->where('created <= ?', $rangeEnd)
            ->order('created', Db::SORT_ASC);

        $db->fetchAll($query, [$posts, 'push']);

        $counts = [];
        $articles = [];
        $totalCount = 0;

        while ($posts->next()) {
            $totalCount++;

            $day = date('Y-m-d', $posts->created);

            $counts[$day] = ($counts[$day] ?? 0) + 1;

            $articles[$day][] = [
                'title' => $posts->title,
                'url' => $posts->permalink,
            ];
        }

        return [
            'counts' => $counts,
            'articles' => $articles,
            'totalCount' => $totalCount,
        ];
    }

    /**
     * 构建日历网格
     *
     * 每周一开始，每周日结束。
     */
    private static function buildCalendar(
        int $rangeStart,
        \DateTimeImmutable $today,
        \DateTimeZone $timezone
    ): array {
        $start = (new \DateTimeImmutable('@' . $rangeStart))
            ->setTimezone($timezone);

        $startDow = (int)$start->format('N') - 1;

        $gridStart = $start->modify("-{$startDow} days");

        $endDow = (int)$today->format('N') - 1;

        $gridEnd = $today->modify('+' . (6 - $endDow) . ' days');

        $weeks = [];
        $current = $gridStart;

        while ($current <= $gridEnd) {
            $week = [];

            for ($day = 0; $day < 7; $day++) {
                $week[] = $current;
                $current = $current->modify('+1 day');
            }

            $weeks[] = $week;
        }

        return $weeks;
    }

    /**
     * 获取月份标签
     */
    private static function getMonthLabels(
        array $weeks,
        int $rangeStart,
        int $today,
        string $labelLang
    ): array {
        $zhMonths = [
            '一', '二', '三', '四', '五', '六',
            '七', '八', '九', '十', '十一', '十二',
        ];

        $monthLabels = [];
        $prevMonth = -1;
        $prevYear = -1;

        foreach ($weeks as $wi => $week) {
            foreach ($week as $date) {
                $timestamp = $date->getTimestamp();

                if ($timestamp < $rangeStart || $timestamp > $today) {
                    continue;
                }

                $month = (int)$date->format('n');
                $year = (int)$date->format('Y');

                if ($month !== $prevMonth || $year !== $prevYear) {
                    $monthLabels[$wi] = $labelLang === 'zh'
                        ? $zhMonths[$month - 1]
                        : $date->format('M');

                    $prevMonth = $month;
                    $prevYear = $year;
                }

                break;
            }
        }

        return $monthLabels;
    }

    /**
     * 根据文章数量获取颜色等级
     */
    private static function getColorLevel(int $count): int
    {
        return min(
            max(0, $count),
            self::MAX_DAILY_COUNT
        );
    }

    /**
     * HTML 转义
     */
    private static function escape($value): string
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    /**
     * JSON 编码
     */
    private static function encodeJson($data): string
    {
        return json_encode(
            $data,
            JSON_UNESCAPED_UNICODE
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT
            | JSON_THROW_ON_ERROR
        );
    }

    /**
     * 获取统计标签
     */
    private static function getTotalLabel(
        int $timeRange,
        string $labelLang,
        int $totalCount
    ): string {
        if ($timeRange < 98) {
            return '';
        }

        if ($labelLang === 'zh') {
            if ($timeRange === 364) {
                $prefix = '近一年，';
            } elseif ($timeRange === 181) {
                $prefix = '近半年，';
            } else {
                $prefix = $timeRange < 148
                    ? ''
                    : '近 ' . ($timeRange + 1) . ' 天，';
            }

            return $prefix . '共 ' . $totalCount . ' 篇';
        }

        if ($timeRange === 364) {
            $prefix = 'The past year, ';
        } elseif ($timeRange === 181) {
            $prefix = 'The past half year, ';
        } else {
            $prefix = $timeRange < 148
                ? ''
                : 'The past ' . ($timeRange + 1) . ' days, ';
        }

        return $prefix . $totalCount . ' articles';
    }

    /**
     * 构建 SVG 月份标签
     */
    private static function renderMonths(
        array $monthLabels,
        int $step,
        int $paddingX,
        int $paddingY
    ): string {
        $html = '';

        foreach ($monthLabels as $wi => $label) {
            $x = $paddingX + self::LABEL_WIDTH + $wi * $step;
            $y = $paddingY + self::MONTH_LABEL_Y;

            $html .= '<text class="hm-month" x="' . $x
                . '" y="' . $y . '">'
                . self::escape($label)
                . '</text>';
        }

        return $html;
    }

    /**
     * 构建 SVG 星期标签
     */
    private static function renderWeekdays(
        string $labelLang,
        int $step,
        int $paddingX,
        int $paddingY
    ): string {
        $labels = $labelLang === 'zh'
            ? [
                0 => '一',
                2 => '三',
                4 => '五',
                6 => '日',
            ]
            : [
                0 => 'Mon',
                2 => 'Wed',
                4 => 'Fri',
                6 => 'Sun',
            ];

        $html = '';

        foreach ($labels as $day => $label) {
            $y = $paddingY
                + self::TOP_OFFSET
                + $day * $step
                + self::CELL_SIZE / 2;

            $html .= '<text class="hm-weekday" x="'
                . ($paddingX + self::LABEL_WIDTH - self::WEEKDAY_GAP)
                . '" y="' . $y . '">'
                . self::escape($label)
                . '</text>';
        }

        return $html;
    }

    /**
     * 构建 SVG 日期方块
     */
    private static function renderCells(
        array $weeks,
        array $counts,
        int $rangeStart,
        int $today,
        int $step,
        string $labelLang,
        int $paddingX,
        int $paddingY
    ): string {
        $html = '';

        foreach ($weeks as $wi => $week) {
            foreach ($week as $di => $date) {
                $timestamp = $date->getTimestamp();
                $dateStr = $date->format('Y-m-d');
                $count = $counts[$dateStr] ?? 0;

                $outOfRange = (
                    $timestamp < $rangeStart
                    || $timestamp > $today
                );

                $x = $paddingX + self::LABEL_WIDTH + $wi * $step;
                $y = $paddingY + self::TOP_OFFSET + $di * $step;

                if ($outOfRange) {
                    $html .= '<rect class="hm-cell hm-out"'
                        . ' x="' . $x . '"'
                        . ' y="' . $y . '"'
                        . ' width="' . self::CELL_SIZE . '"'
                        . ' height="' . self::CELL_SIZE . '"'
                        . ' rx="2"'
                        . ' aria-hidden="true"'
                        . ' pointer-events="none"'
                        . '/>';

                    continue;
                }

                $level = self::getColorLevel($count);

                $label = $labelLang === 'zh'
                    ? $dateStr . '，发布 ' . $count . ' 篇文章'
                    : $dateStr . ', ' . $count . ' articles published';

                $interactive = $count > 0;

                $html .= '<rect'
                    . ' class="hm-cell hm-level-' . $level . '"'
                    . ' x="' . $x . '"'
                    . ' y="' . $y . '"'
                    . ' width="' . self::CELL_SIZE . '"'
                    . ' height="' . self::CELL_SIZE . '"'
                    . ' rx="2"'
                    . ' data-date="' . $dateStr . '"'
                    . ' data-count="' . $count . '"'
                    . ' aria-label="' . self::escape($label) . '"'
                    . ' role="' . ($interactive ? 'button' : 'img') . '"'
                    . ' tabindex="' . ($interactive ? '0' : '-1') . '"'
                    . ' focusable="' . ($interactive ? 'true' : 'false') . '"'
                    . '>';

                $html .= '<title>'
                    . self::escape($label)
                    . '</title>';

                $html .= '</rect>';
            }
        }

        return $html;
    }

    /**
     * 构建 SVG 图例
     */
    private static function renderLegend(
        array $colors,
        string $labelLang,
        string $totalLabel,
        int $canvasWidth,
        int $legendY
    ): string {
        $less = $labelLang === 'zh' ? '少' : 'Less';
        $more = $labelLang === 'zh' ? '多' : 'More';

        $lessWidth = $labelLang === 'zh' ? 12 : 25;
        $moreWidth = $labelLang === 'zh' ? 12 : 31;

        $gap = 4;
        $textGap = 5;

        // 保持图例原有的左右间距
        $padding = self::SVG_PADDING_X + 7;

        $totalWidth = $lessWidth
            + $textGap
            + 5 * self::CELL_SIZE
            + 4 * $gap
            + $textGap
            + $moreWidth;

        $startX = max(
            $padding,
            $canvasWidth - $totalWidth - $padding
        );

        $html = '';

        if ($totalLabel !== '') {
            $html .= '<text class="hm-total" x="' . $padding
                . '" y="' . $legendY . '">'
                . self::escape($totalLabel)
                . '</text>';
        }

        $html .= '<text class="hm-legend-label" x="'
            . $startX . '" y="' . $legendY . '">'
            . self::escape($less)
            . '</text>';

        $x = $startX + $lessWidth + $textGap;

        foreach ($colors as $index => $color) {
            $html .= '<rect class="hm-legend-cell hm-level-' . $index . '"'
                . ' x="' . $x . '"'
                . ' y="' . ($legendY - self::CELL_SIZE / 2 - 1) . '"'
                . ' width="' . self::CELL_SIZE . '"'
                . ' height="' . self::CELL_SIZE . '"'
                . ' rx="2"'
                . '/>';

            $x += self::CELL_SIZE;

            if ($index < count($colors) - 1) {
                $x += $gap;
            }
        }

        $x += $textGap;

        $html .= '<text class="hm-legend-label hm-legend-more" x="'
            . ($canvasWidth - $padding) . '" y="' . $legendY . '">'
            . self::escape($more)
            . '</text>';

        return $html;
    }

    /**
     * 渲染热力图
     */
    private static function render(
        ?int $timeRange = null,
        ?string $colorScheme = null,
        ?string $labelLang = null
    ): string {
        // 1. 配置
        $settings = self::getSettings(
            $timeRange,
            $colorScheme,
            $labelLang
        );

        $timeRange = $settings['timeRange'];
        $colorScheme = $settings['colorScheme'];
        $labelLang = $settings['labelLang'];
        $colors = $settings['colors'];

        // 2. 日期范围
        $dateRange = self::getDateRange($timeRange);

        $rangeStart = $dateRange['rangeStart'];
        $rangeEnd = $dateRange['rangeEnd'];
        $today = $dateRange['today'];
        $timezone = $dateRange['timezone'];

        // 3. 获取文章统计数据
        $stats = self::getPosts($rangeStart, $rangeEnd);

        $counts = $stats['counts'];
        $articles = $stats['articles'];
        $totalCount = $stats['totalCount'];

        // 4. 构建日历网格
        $weeks = self::buildCalendar(
            $rangeStart,
            $today,
            $timezone
        );

        // 5. 月份标签
        $monthLabels = self::getMonthLabels(
            $weeks,
            $rangeStart,
            $today->getTimestamp(),
            $labelLang
        );

        // 6. SVG 尺寸与坐标
        $step = self::CELL_SIZE + self::CELL_GAP;

        $paddingX = self::SVG_PADDING_X;
        $paddingY = self::SVG_PADDING_Y;

        $canvasWidth = $paddingX * 2
            + self::LABEL_WIDTH
            + count($weeks) * $step;

        $canvasHeight = $paddingY * 2
            + self::TOP_OFFSET
            + 7 * $step
            + self::LEGEND_HEIGHT;

        $legendY = $paddingY
            + self::TOP_OFFSET
            + 7 * $step
            + (int)round(self::LEGEND_HEIGHT / 2)
            + 2;

        // 7. SVG 内容
        $monthSvg = self::renderMonths(
            $monthLabels,
            $step,
            $paddingX,
            $paddingY
        );

        $weekdaySvg = self::renderWeekdays(
            $labelLang,
            $step,
            $paddingX,
            $paddingY
        );

        $cellSvg = self::renderCells(
            $weeks,
            $counts,
            $rangeStart,
            $today->getTimestamp(),
            $step,
            $labelLang,
            $paddingX,
            $paddingY
        );

        $totalLabel = self::getTotalLabel(
            $timeRange,
            $labelLang,
            $totalCount
        );

        $legendSvg = self::renderLegend(
            $colors,
            $labelLang,
            $totalLabel,
            $canvasWidth,
            $legendY
        );

        // 8. JS 数据
        $jsArticles = self::encodeJson($articles);

        // 9. 唯一实例 ID
        $uid = 'hm' . substr(
            md5(uniqid('', true)),
            0,
            8
        );

        // 10. HTML
        ob_start();
        ?>

<style>
.heatmap-wrap {
    --hm-level-0: <?= $colors[0] ?>;
    --hm-level-1: <?= $colors[1] ?>;
    --hm-level-2: <?= $colors[2] ?>;
    --hm-level-3: <?= $colors[3] ?>;
    --hm-level-4: <?= $colors[4] ?>;

    --hm-text: #666d68;
    --hm-border: #dedfd9;
    --hm-focus: <?= $colors[4] ?>;

    --hm-tooltip-bg: #fbfaf7;
    --hm-tooltip-text: #454a46;
    --hm-tooltip-date: #777e78;
    --hm-tooltip-border: rgba(100, 110, 100, .16);

    position: relative;
    display: flex;
    justify-content: center;
    max-width: 100%;
    margin-bottom: 1em;
    padding: 16px 0 10px;
    border: 1px solid var(--hm-border);
    border-radius: 6px;
    box-sizing: border-box;
}

.heatmap-svg {
    display: block;
    width: 100%;
    height: auto;
    overflow: visible;
    font-family: -apple-system, BlinkMacSystemFont,
        "Segoe UI", Helvetica, Arial, sans-serif;

    outline: none !important;
    -webkit-tap-highlight-color: transparent;
}

.heatmap-svg:focus,
.heatmap-svg:focus-visible {
    outline: none !important;
}

.heatmap-svg text {
    fill: var(--hm-text);
    font-size: 12px;
    font-weight: 400;
}

.hm-month,
.hm-weekday,
.hm-total,
.hm-legend-label {
    dominant-baseline: middle;
}

.hm-month {
    text-anchor: start;
}

.hm-weekday {
    text-anchor: end;
}

.hm-total {
    text-anchor: start;
}

.hm-legend-label {
    text-anchor: start;
}

.hm-legend-more {
    text-anchor: end;
}

.hm-cell,
.hm-legend-cell {
    stroke: none;
}

/* 各级颜色 */
.hm-level-0 {
    fill: var(--hm-level-0);
}

.hm-level-1 {
    fill: var(--hm-level-1);
}

.hm-level-2 {
    fill: var(--hm-level-2);
}

.hm-level-3 {
    fill: var(--hm-level-3);
}

.hm-level-4 {
    fill: var(--hm-level-4);
}

/* 日期范围以外的占位方块 */
.hm-out {
    fill: none;
    stroke: none;
    pointer-events: none;
}

/* 有文章的日期方块显示可点击光标 */
.hm-cell[data-count]:not([data-count="0"]):not(.hm-out) {
    cursor: pointer;
}

/* 日期方块悬停效果 */
.hm-cell[data-count]:not([data-count="0"]):not(.hm-out):hover {
    stroke: var(--hm-text);
    stroke-width: 1;
}

/* 日期方块获得普通焦点时不显示浏览器默认轮廓 */
.hm-cell:focus {
    outline: none;
}

/* 键盘访问时保留清晰的焦点反馈 */
.hm-cell:focus-visible {
    outline: none;
    stroke: var(--hm-focus);
    stroke-width: 1.5;
    paint-order: stroke;
}

/* Tooltip */
.heatmap-tooltip {
    display: none;
    position: absolute;
    z-index: 9999;

    min-width: min(160px, calc(100% - 8px));
    max-width: min(280px, calc(100% - 8px));

    padding: 6px 10px;
    border: 1px solid var(--hm-tooltip-border);
    border-radius: 6px;

    background: var(--hm-tooltip-bg);
    color: var(--hm-tooltip-text);

    box-shadow: 0 2px 8px rgba(0, 0, 0, .12);

    font-family: -apple-system, BlinkMacSystemFont,
        "Segoe UI", Helvetica, Arial, sans-serif;

    font-size: 12px;
    line-height: 1.5;

    white-space: normal;
    overflow-wrap: anywhere;
    box-sizing: border-box;

    pointer-events: auto;
}

.heatmap-tooltip.is-visible {
    display: block;
}

.heatmap-tooltip .hm-date {
    margin-bottom: 2px;
    color: var(--hm-tooltip-date);
    font-size: 12px;
    line-height: 1.5;
}

.heatmap-tooltip .hm-summary {
    margin-bottom: 5px;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.5;
}

.heatmap-tooltip ul {
    margin: 0;
    padding: 0;
    list-style: none;
}

.heatmap-tooltip li {
    margin: 0;
    padding: 1px 0;
    font-size: 13px;
    line-height: 1.5;
    list-style: none;
}

.heatmap-tooltip a {
    color: inherit;
    text-decoration: none;
}

.heatmap-tooltip a:hover {
    color: var(--hm-focus);
    text-decoration: none;
}

/* 暗色模式 */
html[data-theme="dark"] .heatmap-wrap,
body[data-theme="dark"] .heatmap-wrap,
html.dark .heatmap-wrap,
body.dark .heatmap-wrap,
.dark .heatmap-wrap {
    --hm-level-0: #292d2a;

    --hm-text: #a5aaa4;
    --hm-border: #3a403b;
    --hm-focus: #a1b69a;

    --hm-tooltip-bg: #292e2a;
    --hm-tooltip-text: #e4e6e1;
    --hm-tooltip-date: #a5aaa4;
    --hm-tooltip-border: rgba(190, 200, 190, .14);
}
</style>

<div
    class="heatmap-wrap"
    id="<?= $uid ?>_wrap"
    data-scheme="<?= self::escape($colorScheme) ?>"
    data-lang="<?= self::escape($labelLang) ?>"
>
    <svg
        id="<?= $uid ?>"
        class="heatmap-svg"
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 <?= $canvasWidth ?> <?= $canvasHeight ?>"
        role="group"
        aria-label="<?= self::escape($labelLang === 'zh' ? '文章发布热力图' : 'Article publishing activity heatmap') ?>"
        preserveAspectRatio="xMidYMid meet"
    >
        <g class="hm-months">
            <?= $monthSvg ?>
        </g>

        <g class="hm-weekdays">
            <?= $weekdaySvg ?>
        </g>

        <g class="hm-cells">
            <?= $cellSvg ?>
        </g>

        <g class="hm-legend">
            <?= $legendSvg ?>
        </g>
    </svg>

    <div
        class="heatmap-tooltip"
        id="<?= $uid ?>_tip"
        role="group"
        aria-label="<?= self::escape($labelLang === 'zh' ? '文章列表' : 'Article list') ?>"
        aria-hidden="true"
    ></div>
</div>

<script>
(function () {
    'use strict';

    var svg = document.getElementById('<?= $uid ?>');
    var wrap = document.getElementById('<?= $uid ?>_wrap');
    var tip = document.getElementById('<?= $uid ?>_tip');

    if (!svg || !wrap || !tip) {
        return;
    }

    var articles = <?= $jsArticles ?>;
    var labelLang = wrap.dataset.lang || 'en';

    var hideTimer = null;

    var overCell = false;
    var overTip = false;

    var activeCell = null;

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
     * 判断焦点是否仍在 Tooltip 内
     */
    function hasTipFocus() {
        return tip.contains(document.activeElement);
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
     * 尝试隐藏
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
        hideTimer = setTimeout(tryHide, 600);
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
     * Tooltip 定位
     *
     * 只在显示或切换日期时调用。
     * 不跟随鼠标移动。
     */
    function moveTip(clientX, clientY) {
        var offset = 14;

        var wrapRect = wrap.getBoundingClientRect();

        var mx = clientX - wrapRect.left;
        var my = clientY - wrapRect.top;

        var tipWidth = tip.offsetWidth;
        var tipHeight = tip.offsetHeight;

        var wrapWidth = wrap.clientWidth;
        var wrapHeight = wrap.clientHeight;

        // 默认显示在鼠标右上方
        var x = mx + offset;
        var y = my - tipHeight - offset;

        // 右侧空间不足，显示在左侧
        if (x + tipWidth + 4 > wrapWidth) {
            x = mx - tipWidth - offset;
        }

        // 限制水平方向位置
        x = Math.max(
            4,
            Math.min(x, Math.max(4, wrapWidth - tipWidth - 4))
        );

        // 上方空间不足，显示在下方
        if (y < 4) {
            y = my + offset;
        }

        // 限制垂直方向位置
        y = Math.max(
            4,
            Math.min(y, Math.max(4, wrapHeight - tipHeight - 4))
        );

        tip.style.left = x + 'px';
        tip.style.top = y + 'px';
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
     * 显示 Tooltip
     */
    function showTip(cell, clientX, clientY) {
        clearTimeout(hideTimer);

        if (!cell) {
            return;
        }

        var date = cell.dataset.date;
        var posts = articles[date] || [];

        if (!posts.length) {
            return;
        }

        var count = posts.length;
        var summary = labelLang === 'zh'
            ? '发布了 ' + count + ' 篇文章'
            : 'Published ' + count
                + (count === 1 ? ' article' : ' articles');

        var html = '<div class="hm-date">'
            + escapeHtml(formatDate(date))
            + '</div><div class="hm-summary">'
            + escapeHtml(summary)
            + '</div><ul>';

        for (var i = 0; i < posts.length; i++) {
            /*
             * 保留原有 Typecho permalink 输出方式。
             */
            html += '<li><a href="' + posts[i].url
                + '" target="_blank" rel="noopener">'
                + escapeHtml(posts[i].title)
                + '</a></li>';
        }

        html += '</ul>';

        tip.innerHTML = html;

        tip.classList.add('is-visible');
        tip.setAttribute('aria-hidden', 'false');

        activeCell = cell;

        // 内容显示后测量尺寸并定位
        moveTip(clientX, clientY);
    }

    /**
     * 根据日期方块显示 Tooltip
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

        if (parseInt(cell.dataset.count, 10) > 0) {
            overCell = true;
            showTip(cell, e.clientX, e.clientY);
        } else {
            overCell = false;
            scheduleHide();
        }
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

        if (nextCell && parseInt(nextCell.dataset.count, 10) > 0) {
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
     * 窗口尺寸变化时重新定位当前 Tooltip
     */
    window.addEventListener('resize', function () {
        if (!activeCell || !tip.classList.contains('is-visible')) {
            return;
        }

        moveTipToCell(activeCell);
    });

})();
</script>

<?php
        return ob_get_clean() ?: '';
    }
}
