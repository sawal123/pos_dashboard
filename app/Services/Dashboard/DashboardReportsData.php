<?php

namespace App\Services\Dashboard;

use App\Models\Business;
use App\Models\Outlet;
use App\Services\Dashboard\Reporting\ReportDatasetBuilder;
use App\Services\Dashboard\Reporting\ReportFilters;
use Illuminate\Support\Facades\DB;

/**
 * On-screen accounting report data (DASH-13).
 *
 * Filter normalisation and the accounting queries live in the shared
 * {@see ReportFilters} / {@see ReportDatasetBuilder} pair so the page and the
 * CSV/XLSX/PDF exports can never drift apart.
 */
class DashboardReportsData
{
    public function __construct(
        protected ReportDatasetBuilder $datasetBuilder,
    ) {}

    /**
     * Fetch accounting reports data scoped to the current business and filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function get(?Business $currentBusiness, array $filters = []): array
    {
        $reportFilters = ReportFilters::fromArray($filters);
        $currentFilters = $reportFilters->toArray();
        $periodLabel = $reportFilters->periodLabel();

        // Guard against null business (no tenant).
        if ($currentBusiness === null) {
            return [
                'summary' => [
                    'total_sales' => 0,
                    'total_transactions' => 0,
                    'estimated_gross_profit' => '0.00',
                    'total_expenses' => 0,
                ],
                'salesTrend' => [],
                'paymentBreakdown' => [],
                'expenseBreakdown' => [],
                'promoSummary' => [],
                'priceTierBreakdown' => [],
                'filterOptions' => [
                    'outlets' => [],
                ],
                'currentFilters' => $currentFilters,
                'periodLabel' => $periodLabel,
                'hasAnyReportData' => false,
                'hasFilteredReportData' => false,
            ];
        }

        // Unlimited rows on the screen: the page renders a fixed summary plus
        // the same aggregated sections the exports use.
        $dataset = $this->datasetBuilder->build($currentBusiness, $reportFilters);

        $outlets = Outlet::where('business_id', (int) $currentBusiness->id)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();

        $priceTierBreakdown = $this->buildPriceTierBreakdown($currentBusiness, $reportFilters);

        return [
            'summary' => $dataset->summary,
            'salesTrend' => $dataset->salesTrend,
            'paymentBreakdown' => $dataset->paymentBreakdown,
            'expenseBreakdown' => $dataset->expenseBreakdown,
            'promoSummary' => $dataset->promoSummary,
            'priceTierBreakdown' => $priceTierBreakdown,
            'filterOptions' => [
                'outlets' => $outlets,
            ],
            'currentFilters' => $currentFilters,
            'periodLabel' => $periodLabel,
            'hasAnyReportData' => $dataset->hasAnyReportData,
            'hasFilteredReportData' => $dataset->hasFilteredReportData,
        ];
    }

    /**
     * @return list<array{name: string, count: int, total: int, percentage: float}>
     */
    private function buildPriceTierBreakdown(Business $business, ReportFilters $filters): array
    {
        $query = DB::table('sales')
            ->where('business_id', (int) $business->id)
            ->whereNotIn(DB::raw('LOWER(COALESCE(status, ""))'), ['cancelled', 'canceled', 'batal', 'dibatalkan'])
            ->whereNotIn(DB::raw('LOWER(COALESCE(payment_status, ""))'), ['refund', 'refunded']);

        if ($filters->outletId !== null) {
            $query->where('outlet_id', $filters->outletId);
        }

        $window = $filters->window();
        if ($window['start'] !== null) {
            $query->where('sold_at', '>=', $window['start']->toDateTimeString());
        }
        if ($window['end'] !== null) {
            $query->where('sold_at', '<=', $window['end']->toDateTimeString());
        }

        $rows = $query
            ->selectRaw("COALESCE(NULLIF(price_tier_name, ''), 'Outlet') as tier_label, COUNT(*) as trx_count, SUM(total_amount) as total_revenue")
            ->groupBy('tier_label')
            ->orderByDesc('total_revenue')
            ->get();

        $grandTotal = (int) $rows->sum('total_revenue');

        $result = [];
        foreach ($rows as $row) {
            $revenue = (int) ($row->total_revenue ?? 0);
            $result[] = [
                'name' => (string) ($row->tier_label ?? 'Outlet'),
                'count' => (int) ($row->trx_count ?? 0),
                'total' => $revenue,
                'percentage' => $grandTotal > 0 ? round(($revenue / $grandTotal) * 100, 1) : 0.0,
            ];
        }

        return $result;
    }
}
