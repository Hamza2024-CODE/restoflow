<?php

namespace App\Console\Commands;

use App\Services\SubscriptionBillingService;
use Illuminate\Console\Command;

class ProcessSubscriptionBillingCycles extends Command
{
    protected $signature = 'billing:process-cycles';

    protected $description = 'Process due SaaS subscription renewals, past-due transitions, grace periods, and scheduled plan changes.';

    public function handle(SubscriptionBillingService $billing): int
    {
        $summary = $billing->processDueCycles();

        $this->info('Subscription billing cycles processed.');
        $this->table(
            ['Metric', 'Count'],
            [
                ['Renewals Created', $summary['renewals_created']],
                ['Marked Past Due', $summary['past_due_marked']],
                ['Entered Grace Period', $summary['grace_entered']],
                ['Suspended (Grace Expired)', $summary['suspended']],
                ['Scheduled Downgrades Applied', $summary['downgrades_applied']],
            ]
        );

        return self::SUCCESS;
    }
}
