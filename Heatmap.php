<?php

namespace TypechoPlugin\Heatmap;

use Typecho\Db;
use Typecho\Date;
use Widget\Base\Contents;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 热力图数据与日期计算。
 */
class Heatmap
{
    private const MAX_DAILY_COUNT = 4;
    private const MIN_TIME_RANGE = 0;
    private const MAX_TIME_RANGE = 364;

    /**
     * 获取统计时间范围对应的偏移天数。
     *
     * 用户配置填写的是实际统计天数，
     * 此处转换为日期计算使用的偏移天数。
     */
    private static function getTimeRange(
        string $preset,
        $customDays
    ): int {
        $presets = [
            'year' => 364,
            'halfYear' => 181,
            'month' => 29,
            'week' => 6,
        ];

        if (isset($presets[$preset])) {
            return $presets[$preset];
        }

        if ($preset === 'custom') {
            $days = filter_var(
                $customDays,
                FILTER_VALIDATE_INT
            );

            if ($days === false) {
                $days = 90;
            }

            $days = max(1, min(365, $days));

            return $days - 1;
        }

        return 364;
    }

    /**
     * 解析 Typecho Checkbox 配置。
     */
    private static function isSettingEnabled(
        $value,
        bool $default = true
    ): bool {
        if ($value === null) {
            return $default;
        }

        if (is_array($value)) {
            return in_array('1', $value, true)
                || in_array(1, $value, true);
        }

        if (is_bool($value)) {
            return $value;
        }

        return !in_array(
            strtolower(trim((string)$value)),
            ['', '0', 'false', 'off', 'no'],
            true
        );
    }

    public static function getSettings(
        ?int $timeRange,
        ?string $colorScheme,
        ?string $labelLang
    ): array {
        $options = Options::alloc()->plugin('Heatmap');

        if ($timeRange === null) {
            $timeRange = self::getTimeRange(
                (string)($options->timeRangePreset ?? 'year'),
                $options->customDays ?? 90
            );
        }

        $colorScheme = $colorScheme ?? ($options->colorScheme ?? 'green');
        $labelLang = $labelLang ?? ($options->labelLang ?? 'en');

        $timeRange = max(
            self::MIN_TIME_RANGE,
            min(self::MAX_TIME_RANGE, $timeRange)
        );

        if (!isset(Plugin::getPalettes()[$colorScheme])) {
            $colorScheme = 'green';
        }

        if (!in_array($labelLang, ['zh', 'en'], true)) {
            $labelLang = 'en';
        }

        return [
            'timeRange' => $timeRange,
            'colorScheme' => $colorScheme,
            'labelLang' => $labelLang,
            'colors' => Plugin::getPalettes()[$colorScheme],
            'showMonths' => self::isSettingEnabled(
                $options->showMonths ?? null
            ),
            'showWeekdays' => self::isSettingEnabled(
                $options->showWeekdays ?? null
            ),
            'showLegend' => self::isSettingEnabled(
                $options->showLegend ?? null
            ),
        ];
    }

    public static function getDateRange(int $timeRange): array
    {
        $timezone = new \DateTimeZone(date_default_timezone_get());

        // 保留 Typecho 的时区修正逻辑。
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

    public static function getPosts(int $rangeStart, int $rangeEnd): array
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

    public static function buildCalendar(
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

    public static function getMonthLabels(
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

    public static function getColorLevel(int $count): int
    {
        return min(
            max(0, $count),
            self::MAX_DAILY_COUNT
        );
    }

    public static function escape($value): string
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    public static function encodeJson($data): string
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

    public static function getTotalLabel(
        int $timeRange,
        string $labelLang,
        int $totalCount
    ): string {
        if ($labelLang === 'zh') {
            if ($timeRange === 364) {
                $prefix = '近一年，';
            } elseif ($timeRange === 181) {
                $prefix = '近半年，';
            } elseif ($timeRange === 29) {
                $prefix = '近一个月，';
            } elseif ($timeRange === 6) {
                $prefix = '近一周，';
            } elseif ($timeRange < 98) {
                return '';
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
        } elseif ($timeRange === 29) {
            $prefix = 'The past month, ';
        } elseif ($timeRange === 6) {
            $prefix = 'The past week, ';
        } elseif ($timeRange < 98) {
            return '';
        } else {
            $prefix = $timeRange < 148
                ? ''
                : 'The past ' . ($timeRange + 1) . ' days, ';
        }

        return $prefix . $totalCount . ' articles';
    }

    /**
     * 组织统计数据并交给 SVG 渲染器输出。
     */
    public static function render(
        ?int $timeRange = null,
        ?string $colorScheme = null,
        ?string $labelLang = null
    ): string {
        $settings = self::getSettings($timeRange, $colorScheme, $labelLang);

        $dateRange = self::getDateRange($settings['timeRange']);

        $stats = self::getPosts(
            $dateRange['rangeStart'],
            $dateRange['rangeEnd']
        );

        $weeks = self::buildCalendar(
            $dateRange['rangeStart'],
            $dateRange['today'],
            $dateRange['timezone']
        );

        $monthLabels = self::getMonthLabels(
            $weeks,
            $dateRange['rangeStart'],
            $dateRange['today']->getTimestamp(),
            $settings['labelLang']
        );

        return Renderer::render([
            'settings' => $settings,
            'dateRange' => $dateRange,
            'stats' => $stats,
            'weeks' => $weeks,
            'monthLabels' => $monthLabels,
        ]);
    }
}
