<?php

namespace D3Creative\Headcount\View;

use Illuminate\Support\HtmlString;

/**
 * Hover text for a segment of the daily chart or a share bar.
 *
 * With the addon's stylesheet published it's a data attribute the stylesheet
 * shows as soon as the pointer is over the segment. Without it, say on a host
 * that deploys without running statamic:install, it falls back to a title,
 * which the browser shows after a pause, rather than to nothing.
 */
final class Tooltip
{
    /** Where Statamic publishes resources/css/headcount.css, under public/. */
    public const STYLESHEET = 'vendor/statamic-headcount/css/headcount.css';

    /**
     * @param  float  $at  Where the segment's middle sits along its bar, 0 to 1,
     *                     so a tip near either end opens inward.
     */
    public static function attributes(string $text, float $at = 0.5): HtmlString
    {
        if (! self::styled()) {
            return new HtmlString('title="' . e($text) . '"');
        }

        $align = match (true) {
            $at < 1 / 3 => 'start',
            $at > 2 / 3 => 'end',
            default => 'center',
        };

        return new HtmlString('data-headcount-tip="' . e($text) . '" data-headcount-tip-align="' . $align . '"');
    }

    public static function styled(): bool
    {
        return is_file(public_path(self::STYLESHEET));
    }
}
