<?php

namespace TypechoPlugin\Heatmap;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * Tooltip HTML 结构。
 */
class Tooltip
{
    public static function render(string $uid, string $labelLang): string
    {
        $label = $labelLang === 'zh' ? '文章列表' : 'Article list';

        return '<div'
            . ' class="heatmap-tooltip"'
            . ' id="' . htmlspecialchars($uid . '_tip', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
            . ' role="group"'
            . ' aria-label="' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
            . ' aria-hidden="true"'
            . '></div>';
    }
}
