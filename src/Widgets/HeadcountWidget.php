<?php

namespace D3Creative\Headcount\Widgets;

use D3Creative\Headcount\Reports\Report;
use D3Creative\Headcount\Support\Permission;
use Statamic\Widgets\Widget;

/**
 * Dashboard summary. Add it in config/statamic/cp.php:
 *
 *   'widgets' => [['type' => 'headcount', 'width' => 50]],
 */
class HeadcountWidget extends Widget
{
    protected static $handle = 'headcount';

    public function html(): string
    {
        // Same permission as the utility, not every dashboard user.
        if (! Permission::canView()) {
            return '';
        }

        $days = (int) ($this->config('days') ?? config('headcount.widget.days', 7));

        return (string) view('headcount::widgets.headcount', [
            'report' => Report::make(max(1, min(90, $days))),
        ]);
    }
}
