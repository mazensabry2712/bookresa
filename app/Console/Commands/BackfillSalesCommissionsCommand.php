<?php

namespace App\Console\Commands;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Models\SalesCommission;
use App\Domain\Sales\Services\RecordSalesCommission;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

final class BackfillSalesCommissionsCommand extends Command
{
    protected $signature = 'bookresa:backfill-sales-commissions
        {--from= : First paid date to inspect (YYYY-MM-DD)}
        {--to= : Last paid date to inspect (YYYY-MM-DD)}
        {--execute : Create missing commissions; otherwise perform a dry run}
        {--limit=10000 : Maximum number of candidate payments to inspect}';

    protected $description = 'Safely backfill eligible commissions for historically collected attributed payments.';

    public function handle(RecordSalesCommission $recorder): int
    {
        $execute = (bool) $this->option('execute');
        $from = trim((string) $this->option('from'));
        $to = trim((string) $this->option('to'));
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);

        if ($limit === false || $limit < 1 || $limit > 100000) {
            $this->error('The --limit value must be between 1 and 100000.');

            return self::INVALID;
        }

        if ($execute && $from === '') {
            $this->error('Execution requires an explicit --from date. Run a dry-run first.');

            return self::INVALID;
        }

        try {
            $fromDate = $from !== '' ? CarbonImmutable::parse($from, 'UTC')->startOfDay() : null;
            $toDate = $to !== '' ? CarbonImmutable::parse($to, 'UTC')->endOfDay() : null;
        } catch (Throwable) {
            $this->error('Dates must use YYYY-MM-DD format.');

            return self::INVALID;
        }

        if ($fromDate !== null && $toDate !== null && $toDate->lessThan($fromDate)) {
            $this->error('The --to date must be on or after --from.');

            return self::INVALID;
        }

        $payableTypes = [
            (new Subscription)->getMorphClass(),
            (new WorkspaceFeatureInvoice)->getMorphClass(),
        ];

        foreach ([$from, $to] as $date) {
            if ($date !== '' && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date)) {
                $this->error('Dates must use YYYY-MM-DD format.');

                return self::INVALID;
            }
        }

        $payableTypes = [
            (new Subscription)->getMorphClass(),
            (new WorkspaceFeatureInvoice)->getMorphClass(),
        ];

        $query = Payment::withoutGlobalScopes()
            ->whereIn('payable_type', $payableTypes)
            ->where('status', PaymentStatus::Paid->value)
            ->whereNotNull('paid_at')
            ->whereRaw('amount_minor > refunded_amount_minor')
            ->whereExists(function ($subquery): void {
                $subquery->selectRaw('1')
                    ->from('sales_leads')
                    ->join('sales_representatives', 'sales_representatives.id', '=', 'sales_leads.representative_id')
                    ->whereColumn('sales_leads.tenant_id', 'payments.tenant_id')
                    ->where('sales_leads.status', '<>', 'lost')
                    ->where('sales_representatives.status', 'active');
            })
            ->whereNotExists(function ($subquery): void {
                $subquery->selectRaw('1')
                    ->from('sales_commissions')
                    ->whereColumn('sales_commissions.payment_id', 'payments.id');
            })
            ->when($fromDate !== null, fn ($payments) => $payments->where('paid_at', '>=', $fromDate))
            ->when($toDate !== null, fn ($payments) => $payments->where('paid_at', '<=', $toDate))
            ->orderBy('id');

        $candidateIds = (clone $query)->limit($limit)->pluck('id');
        $candidateCount = $candidateIds->count();

        $this->info("Candidate eligible payments: {$candidateCount} (limit {$limit})");
        $this->line('Candidates require an active representative, an existing non-lost attribution, an eligible payable type and a confirmed paid payment.');

        if (!$execute) {
            $this->comment('Dry run only. No commission rows were created. Add --execute after reviewing this date range.');

            return self::SUCCESS;
        }

        $processed = 0;
        $created = 0;
        $errors = 0;

        foreach ($candidateIds->chunk(100) as $paymentIds) {
            $payments = Payment::withoutGlobalScopes()
                ->whereIn('id', $paymentIds->all())
                ->orderBy('id')
                ->get();

            foreach ($payments as $payment) {
                $processed++;
                $existed = SalesCommission::query()
                    ->where('payment_id', $payment->getKey())
                    ->exists();

                try {
                    $recorder->sync($payment);

                    if (!$existed && SalesCommission::query()->where('payment_id', $payment->getKey())->exists()) {
                        $created++;
                    }
                } catch (Throwable $exception) {
                    report($exception);
                    $errors++;
                    $this->warn("Payment {$payment->getKey()} failed; inspect the application log.");
                }
            }
        }

        $this->info("Inspected {$processed} payment(s); created {$created} commission(s); errors {$errors}.");

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
