<?php

namespace App\Console\Commands;

use App\Domain\Billing\Services\FinalizeWorkspaceFeatureSelectionCancellations;
use Illuminate\Console\Command;

final class FinalizeWorkspaceFeatureSelectionCancellationsCommand extends Command
{
    protected $signature = 'bookresa:finalize-workspace-feature-cancellations';

    protected $description = 'Finalize workspace feature cancellations after their paid access period ends.';

    public function handle(FinalizeWorkspaceFeatureSelectionCancellations $cancellations): int
    {
        $finalized = $cancellations->handle();

        $this->info("Finalized {$finalized} workspace feature cancellation(s).");

        return self::SUCCESS;
    }
}
