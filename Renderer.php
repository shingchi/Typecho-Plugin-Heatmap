<?php

namespace TypechoPlugin\Heatmap;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * SVG 结构与资源标签渲染。
 */
class Renderer
{
    private const CELL_SIZE = 10;
    private const CELL_GAP = 3;
    private const LABEL_WIDTH = 28;
    private const WEEKDAY_GAP = 5;
    private const MONTH_LABEL_Y = 10;
    private const TOP_OFFSET = 20;
    private const LEGEND_HEIGHT = 24;
    private const SVG_PADDING_X = 8;
    private const SVG_PADDING_Y = 6;
    private const MIN_CANVAS_WIDTH = 180;

    private static function escape($value): string
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    private static function getColorLevel(int $count): int
    {
        return min(max(0, $count - 1), 3);
    }

    public static function renderMonths(
        array $monthLabels,
        int $step,
        int $paddingX,
        int $paddingY,
        int $labelWidth
    ): string {
        $html = '';

        foreach ($monthLabels as $wi => $label) {
            $x = $paddingX + $labelWidth + $wi * $step;
            $y = $paddingY + self::MONTH_LABEL_Y;

            $html .= '<text class="hm-month" x="' . $x
                . '" y="' . $y . '">'
                . self::escape($label)
                . '</text>';
        }

        return $html;
    }

    public static function renderWeekdays(
        string $labelLang,
        int $step,
        int $paddingX,
        int $paddingY,
        int $labelWidth,
        int $topOffset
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
                + $topOffset
                + $day * $step
                + self::CELL_SIZE / 2;

            $html .= '<text class="hm-weekday" x="'
                . ($paddingX + $labelWidth - self::WEEKDAY_GAP)
                . '" y="' . $y . '">'
                . self::escape($label)
                . '</text>';
        }

        return $html;
    }

    public static function renderCells(
        array $weeks,
        array $counts,
        int $rangeStart,
        int $today,
        int $step,
        string $labelLang,
        int $paddingX,
        int $paddingY,
        int $labelWidth,
        int $topOffset
    ): string {
        $html = '';

        foreach ($weeks as $wi => $week) {
            foreach ($week as $di => $date) {
                $timestamp = $date->getTimestamp();
                $dateStr = $date->format('Y-m-d');
                $count = (int)($counts[$dateStr] ?? 0);

                $outOfRange = (
                    $timestamp < $rangeStart
                    || $timestamp > $today
                );

                $x = $paddingX + $labelWidth + $wi * $step;
                $y = $paddingY + $topOffset + $di * $step;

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

                $label = $labelLang === 'zh'
                    ? $dateStr . '，发布 ' . $count . ' 篇文章'
                    : $dateStr . ', ' . $count . ' articles published';

                $interactive = $count > 0;

                $colorClass = $interactive
                    ? 'hm-level-' . self::getColorLevel($count)
                    : 'hm-empty';

                $html .= '<rect'
                    . ' class="hm-cell ' . $colorClass . '"'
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
                    . '/>';
            }
        }

        return $html;
    }

    public static function renderLegend(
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
        $padding = self::SVG_PADDING_X + 16;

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

        $html .= '<rect class="hm-legend-cell hm-empty"'
            . ' x="' . $x . '"'
            . ' y="' . ($legendY - self::CELL_SIZE / 2 - 1) . '"'
            . ' width="' . self::CELL_SIZE . '"'
            . ' height="' . self::CELL_SIZE . '"'
            . ' rx="2"'
            . '/>';

        $x += self::CELL_SIZE + $gap;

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

        $html .= '<text class="hm-legend-label hm-legend-more" x="'
            . ($canvasWidth - $padding) . '" y="' . $legendY . '">'
            . self::escape($more)
            . '</text>';

        return $html;
    }

    public static function render(array $data): string
    {
        $settings = $data['settings'];
        $dateRange = $data['dateRange'];
        $stats = $data['stats'];
        $weeks = $data['weeks'];
        $monthLabels = $data['monthLabels'];

        $timeRange = $settings['timeRange'];
        $colorScheme = $settings['colorScheme'];
        $labelLang = $settings['labelLang'];
        $colors = $settings['colors'];

        $showMonths = $settings['showMonths'];
        $showWeekdays = $settings['showWeekdays'];
        $showLegend = $settings['showLegend'];

        $rangeStart = $dateRange['rangeStart'];
        $todayTimestamp = $dateRange['today']->getTimestamp();

        $step = self::CELL_SIZE + self::CELL_GAP;
        $paddingX = self::SVG_PADDING_X;
        $paddingY = self::SVG_PADDING_Y;

        $labelWidth = $showWeekdays
            ? self::LABEL_WIDTH
            : 0;

        $topOffset = $showMonths
            ? self::TOP_OFFSET
            : self::SVG_PADDING_Y;

        $legendHeight = $showLegend
            ? self::LEGEND_HEIGHT
            : 0;

        $contentWidth = $paddingX * 2
            + $labelWidth
            + count($weeks) * $step;

        $canvasWidth = $showLegend
            ? max(self::MIN_CANVAS_WIDTH, $contentWidth)
            : $contentWidth;

        $canvasHeight = $paddingY * 2
            + $topOffset
            + 7 * $step
            + $legendHeight;

        $legendY = $paddingY
            + $topOffset
            + 7 * $step
            + (int)round(self::LEGEND_HEIGHT / 2)
            + 2;

        $monthSvg = $showMonths
            ? self::renderMonths(
                $monthLabels,
                $step,
                $paddingX,
                $paddingY,
                $labelWidth
            )
            : '';

        $weekdaySvg = $showWeekdays
            ? self::renderWeekdays(
                $labelLang,
                $step,
                $paddingX,
                $paddingY,
                $labelWidth,
                $topOffset
            )
            : '';

        $cellSvg = self::renderCells(
            $weeks,
            $stats['counts'],
            $rangeStart,
            $todayTimestamp,
            $step,
            $labelLang,
            $paddingX,
            $paddingY,
            $labelWidth,
            $topOffset
        );

        $legendSvg = '';

        if ($showLegend) {
            $totalLabel = Heatmap::getTotalLabel(
                $timeRange,
                $labelLang,
                $stats['totalCount']
            );

            $legendSvg = self::renderLegend(
                $colors,
                $labelLang,
                $totalLabel,
                $canvasWidth,
                $legendY
            );
        }

        $uid = 'hm' . substr(md5(uniqid('', true)), 0, 8);

        $style = '--hm-level-0:' . $colors[0] . ';'
            . '--hm-level-1:' . $colors[1] . ';'
            . '--hm-level-2:' . $colors[2] . ';'
            . '--hm-level-3:' . $colors[3] . ';'
            . '--hm-focus:' . $colors[3] . ';';

        $pluginUrl = rtrim(
            (string)\Widget\Options::alloc()->pluginUrl,
            '/'
        ) . '/Heatmap/assets/';

        $heatmapCss = $pluginUrl . 'heatmap.css?v='
            . self::assetVersion(__DIR__ . '/assets/heatmap.css');

        // 改为合并css 去掉
        // $tooltipCss = $pluginUrl . 'tooltip.css?v='
        //     . self::assetVersion(__DIR__ . '/assets/tooltip.css');

        $tooltipJs = $pluginUrl . 'tooltip.js?v='
            . self::assetVersion(__DIR__ . '/assets/tooltip.js');

        ob_start();
        ?>
<link rel="stylesheet" href="<?= self::escape($heatmapCss) ?>">
<div
    class="heatmap"
    id="<?= $uid ?>_container"
    data-scheme="<?= self::escape($colorScheme) ?>"
    data-lang="<?= self::escape($labelLang) ?>"
    data-articles="<?= self::escape(Heatmap::encodeJson($stats['articles'])) ?>"
>
    <div class="heatmap-scroll">
        <svg
            id="<?= $uid ?>"
            class="heatmap-svg"
            style="<?= self::escape($style) ?>"
            xmlns="http://www.w3.org/2000/svg"
            width="<?= $canvasWidth ?>"
            height="<?= $canvasHeight ?>"
            viewBox="0 0 <?= $canvasWidth ?> <?= $canvasHeight ?>"
            role="group"
            aria-label="<?= self::escape($labelLang === 'zh' ? '文章发布热力图' : 'Article publishing activity heatmap') ?>"
            preserveAspectRatio="xMinYMin meet"
        >
            <g class="hm-months"><?= $monthSvg ?></g>
            <g class="hm-weekdays"><?= $weekdaySvg ?></g>
            <g class="hm-cells"><?= $cellSvg ?></g>
            <g class="hm-legend"><?= $legendSvg ?></g>
        </svg>
    </div>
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
