<?php

namespace D3Creative\Headcount\View;

/**
 * The colours the utility and the widget use, as CSS custom properties set
 * inline on each view's root element.
 *
 * These are the light values. Statamic 6 drops <style> tags from utility
 * views, so the dark ones live in resources/css/headcount.css, which
 * overrides these under the Control Panel's .dark class using Statamic's own
 * theme colours. Without that stylesheet published, the views stay light,
 * which still reads well on a dark Control Panel.
 */
final class Theme
{
    /** One per type of traffic. The same in light and dark mode. */
    public const PALETTE = [
        'humans' => '#456990',
        'suspected' => '#EF767A',
        'bots' => '#49BEAA',
    ];

    public const LIGHT = [
        'card' => '#ffffff',
        'card-border' => '#e2e8f0',
        'text' => '#1e293b',
        'heading' => '#0f172a',
        'label' => '#334155',
        'muted' => '#475569',
        'faint' => '#64748b',
        // Table header rule, and the lighter rule between rows.
        'border' => '#e2e8f0',
        'line' => '#f1f5f9',
        // Tinted backgrounds: the period switch, the current chip, share
        // tracks and inline code.
        'fill' => '#f1f5f9',
        // The current period, raised out of the fill.
        'raised' => '#ffffff',
        'raised-shadow' => '0 1px 2px rgba(15,23,42,.12)',
        'axis' => '#cbd5e1',
        'link' => '#1d4ed8',
        'verified' => '#15803d',
        'fake' => '#b91c1c',
        // The NGINX rules, light on dark in both modes.
        'code-block' => '#0f172a',
        'code-text' => '#e2e8f0',
        // Outside the cards, on the Control Panel's own background, so
        // translucent to suit either mode.
        'divider' => 'rgba(148,163,184,.4)',
        'error-bg' => '#fef2f2',
        'error-border' => '#fecaca',
        'error-text' => '#7f1d1d',
        'warning-bg' => '#fffbeb',
        'warning-border' => '#fde68a',
        'warning-text' => '#78350f',
        'info-bg' => '#f0f9ff',
        'info-border' => '#bae6fd',
        'info-text' => '#0c4a6e',
    ];

    /**
     * The inline style declarations for a view's root element.
     */
    public static function variables(): string
    {
        $declarations = [];

        foreach (self::PALETTE + self::LIGHT as $name => $value) {
            $declarations[] = "--headcount-{$name}:{$value};";
        }

        return implode(' ', $declarations);
    }
}
