<?php

namespace D3Creative\BotsVsPeople\Widgets;

use D3Creative\BotsVsPeople\Reports\Report;
use D3Creative\BotsVsPeople\Support\Permission;
use Statamic\Widgets\Widget;

/**
 * Dashboard summary. Add it in config/statamic/cp.php:
 *
 *   'widgets' => [['type' => 'bots_vs_people', 'width' => 50]],
 */
class BotsVsPeopleWidget extends Widget
{
    protected static $handle = 'bots_vs_people';

    public function html(): string
    {
        // Same permission as the utility, not every dashboard user.
        if (! Permission::canView()) {
            return '';
        }

        $days = (int) ($this->config('days') ?? config('bots-vs-people.widget.days', 7));

        return (string) view('bots-vs-people::widgets.bots-vs-people', [
            'report' => Report::make(max(1, min(90, $days))),
        ]);
    }
}
