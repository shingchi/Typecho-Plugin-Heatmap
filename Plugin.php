<?php

namespace TypechoPlugin\Heatmap;

use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Radio;
use Typecho\Widget\Helper\Form\Element\Text;
use Typecho\Widget\Helper\Form\Element\Checkbox;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 文章发布热力图
 *
 * @package  Heatmap
 * @author   shingchi
 * @version  3.0.0
 * @link     https://github.com/shingchi/Typecho-Plugin-Heatmap
 */
class Plugin implements PluginInterface
{
    private static $palettes = [
        'green' => ['#C8D5C2', '#A2B69A', '#78936F', '#536F4E'],
        'yellow' => ['#E8D9AE', '#D8C27D', '#C2A34F', '#967B36'],
        'blue' => ['#C3D1DA', '#96ACBB', '#6D899D', '#4B687D'],
        'red' => ['#E2C2B2', '#CD9B83', '#B87860', '#925943'],
    ];

    public static function getPalettes(): array
    {
        return self::$palettes;
    }

    public static function activate(): void
    {
    }

    public static function deactivate(): void
    {
    }

    public static function config(Form $form): void
    {
        $timeRangePreset = new Radio(
            'timeRangePreset',
            [
                'year' => '最近一年',
                'halfYear' => '最近半年',
                'month' => '最近一个月',
                'custom' => '自定义天数',
            ],
            'year',
            '统计时间范围',
            '选择热力图统计的时间范围。'
        );
        $form->addInput($timeRangePreset);

        $customDays = new Text(
            'customDays',
            null,
            90,
            '自定义天数',
            '选择「自定义天数」时生效，填写实际统计天数，最小 1 天，最大 365 天。'
        );
        $form->addInput($customDays);

        $palettes = self::$palettes;

        $colorScheme = new Radio(
            'colorScheme',
            [
                'green' => '鼠尾草绿 ' . self::getPaletteHtml($palettes['green']),
                'yellow' => '琥珀黄 ' . self::getPaletteHtml($palettes['yellow']),
                'blue' => '石板蓝 ' . self::getPaletteHtml($palettes['blue']),
                'red' => '赤陶红 ' . self::getPaletteHtml($palettes['red']),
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
            'zh',
            '标签语言',
            '月份与星期标签的显示语言'
        );
        $form->addInput($labelLang);

        $showMonths = new Checkbox(
            'showMonths',
            [
                '1' => '显示月份标签',
            ],
            ['1'],
            '月份标签',
            '控制热力图顶部月份名称的显示。'
        );
        $form->addInput($showMonths);

        $showWeekdays = new Checkbox(
            'showWeekdays',
            [
                '1' => '显示星期标签',
            ],
            ['1'],
            '星期标签',
            '控制热力图左侧星期名称的显示。'
        );
        $form->addInput($showWeekdays);

        $showTotal = new Checkbox(
            'showTotal',
            [
                '1' => '显示文章总数',
            ],
            ['1'],
            '文章总数',
            '控制底部统计文字的显示。'
        );
        $form->addInput($showTotal);

        $showColorScale = new Checkbox(
            'showColorScale',
            [
                '1' => '显示颜色等级',
            ],
            ['1'],
            '颜色等级',
            '控制底部颜色等级方块的显示。'
        );
        $form->addInput($showColorScale);

        $showLegendLabels = new Checkbox(
            'showLegendLabels',
            [
                '1' => '显示「少 / 多」文字',
            ],
            ['1'],
            '图例文字',
            '控制颜色等级两侧辅助文字的显示。'
        );
        $form->addInput($showLegendLabels);
    }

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
     * 对外输出入口。
     *
     * 模板调用：
     * \TypechoPlugin\Heatmap\Plugin::output();
     */
    public static function output(
        ?int $timeRange = null,
        ?string $colorScheme = null,
        ?string $labelLang = null
    ): void {
        echo Heatmap::render($timeRange, $colorScheme, $labelLang);
    }
}
