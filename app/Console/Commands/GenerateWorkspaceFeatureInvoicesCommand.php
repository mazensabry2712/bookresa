<?php

namespace App\Console\Commands;

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Services\GenerateWorkspaceFeatureInvoice;
use App\Domain\Billing\Services\MarkOverdueWorkspaceFeatureInvoices;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

final class GenerateWorkspaceFeatureInvoicesCommand extends Command
{
    protected $signature = 'bookresa:generate-workspace-feature-invoices';

    protected $description = 'Issue due consolidated invoices for selected workspace features.';

    public function handle(
        GenerateWorkspaceFeatureInvoice $invoices,
        MarkOverdueWorkspaceFeatureInvoices $overdueInvoices,
    ): int {
        $overdueFailed = 0;
        $markedPastDue = $overdueInvoices->handle(null, $overdueFailed);
        $issued = 0;
        $existing = 0;
        $skipped = 0;
        $failed = $overdueFailed;

        WorkspaceFeatureBillingAccount::withoutGlobalScopes()
            ->whereIn('status', [
                WorkspaceFeatureBillingAccountStatus::Trialing->value,
                WorkspaceFeatureBillingAccountStatus::Active->value,
                WorkspaceFeatureBillingAccountStatus::PastDue->value,
            ])
            ->whereNotNull('next_invoice_at')
            ->where('next_invoice_at', '<=', now())
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('workspace_feature_invoices')
                    ->whereColumn('workspace_feature_invoices.billing_account_id', 'workspace_feature_billing_accounts.id')
                    ->where('workspace_feature_invoices.status', 'open');
            })
            ->orderBy('id')
            ->chunkById(100, function (Collection $accounts) use ($invoices, &$issued, &$existing, &$skipped, &$failed): void {
                /** @var Collection<int, WorkspaceFeatureBillingAccount> $accounts */
                foreach ($accounts as $account) {
                    try {
                        $invoice = $invoices->handle($account);

                        if ($invoice === null) {
                            $skipped++;

                            continue;
                        }

                        if ($invoice->wasRecentlyCreated) {
                            $issued++;
                        } else {
                            $existing++;
                        }
                    } catch (Throwable $exception) {
                        report($exception);
                        $failed++;

                        $this->error(sprintf(
                            'Workspace feature billing account #%d failed; later accounts will continue. Inspect the application log for details.',
                            (int) $account->getKey(),
                        ));
                    }
                }
            });

        $this->info("Marked {$markedPastDue} overdue invoice(s); issued {$issued} invoice(s); found {$existing} existing invoice(s); skipped {$skipped} account(s); failed {$failed} invoice/account operation(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
