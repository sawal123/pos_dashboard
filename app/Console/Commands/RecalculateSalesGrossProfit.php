<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\Sale;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RecalculateSalesGrossProfit extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sales:recalculate-gross-profit
        {--business_id= : ID bisnis target}
        {--all : Proses seluruh bisnis}
        {--from= : Tanggal mulai (YYYY-MM-DD)}
        {--to= : Tanggal selesai (YYYY-MM-DD)}
        {--dry-run : Simulasi tanpa menyimpan perubahan}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Hitung ulang cost_snapshot, line_cost, dan gross_profit transaksi dari HPP produk saat ini';

    public function handle(): int
    {
        $businessId = $this->option('business_id');
        $all = (bool) $this->option('all');
        $fromOpt = $this->option('from');
        $toOpt = $this->option('to');
        $dryRun = (bool) $this->option('dry-run');

        if (! $all && ($businessId === null || $businessId === '')) {
            $this->error('Harap tentukan --business_id=<id> atau gunakan --all.');

            return self::FAILURE;
        }

        $from = null;
        if (is_string($fromOpt) && trim($fromOpt) !== '') {
            try {
                $from = Carbon::createFromFormat('Y-m-d', trim($fromOpt))->startOfDay();
            } catch (\Throwable) {
                $this->error('Format --from harus YYYY-MM-DD.');

                return self::FAILURE;
            }
        }

        $to = null;
        if (is_string($toOpt) && trim($toOpt) !== '') {
            try {
                $to = Carbon::createFromFormat('Y-m-d', trim($toOpt))->endOfDay();
            } catch (\Throwable) {
                $this->error('Format --to harus YYYY-MM-DD.');

                return self::FAILURE;
            }
        }

        $query = Sale::query()->with(['items.product']);

        if (! $all && $businessId !== null && $businessId !== '') {
            $query->where('business_id', (int) $businessId);
        }

        if ($from !== null) {
            $query->where('sold_at', '>=', $from);
        }

        if ($to !== null) {
            $query->where('sold_at', '<=', $to);
        }

        $checked = 0;
        $updated = 0;
        $beforeSum = 0.0;
        $afterSum = 0.0;

        $query->chunkById(100, function ($sales) use (&$checked, &$updated, &$beforeSum, &$afterSum, $dryRun): void {
            foreach ($sales as $sale) {
                $checked++;
                $oldGrossProfit = (float) $sale->gross_profit;
                $beforeSum += $oldGrossProfit;

                $newTotalCost = 0.0;
                $itemUpdates = [];

                foreach ($sale->items as $item) {
                    $product = $item->product;
                    $unitCost = $product instanceof Product
                        ? round((float) $product->cost, 2)
                        : round((float) $item->cost_snapshot, 2);
                    $lineCost = round($unitCost * (float) $item->quantity, 2);
                    $newTotalCost += $lineCost;

                    if (
                        round((float) $item->cost_snapshot, 2) !== $unitCost
                        || round((float) $item->line_cost, 2) !== $lineCost
                    ) {
                        $itemUpdates[] = [
                            'item' => $item,
                            'cost_snapshot' => number_format($unitCost, 2, '.', ''),
                            'line_cost' => number_format($lineCost, 2, '.', ''),
                        ];
                    }
                }

                $taxableSubtotal = max(0, (int) $sale->subtotal - (int) $sale->discount_amount);
                $newGrossProfit = round($taxableSubtotal - $newTotalCost, 2);
                $afterSum += $newGrossProfit;

                $saleChanged = round($oldGrossProfit, 2) !== $newGrossProfit;

                if ($itemUpdates !== [] || $saleChanged) {
                    $updated++;

                    if (! $dryRun) {
                        DB::transaction(function () use ($itemUpdates, $sale, $saleChanged, $newGrossProfit): void {
                            foreach ($itemUpdates as $entry) {
                                $entry['item']->forceFill([
                                    'cost_snapshot' => $entry['cost_snapshot'],
                                    'line_cost' => $entry['line_cost'],
                                ])->saveQuietly();
                            }

                            if ($saleChanged) {
                                $sale->forceFill([
                                    'gross_profit' => number_format($newGrossProfit, 2, '.', ''),
                                ])->saveQuietly();
                            }
                        });
                    }
                }
            }
        });

        $mode = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$mode}Diperiksa: {$checked} transaksi | Diperbarui: {$updated} transaksi");
        $this->line(sprintf('Total gross_profit sebelum: %s | sesudah: %s', number_format($beforeSum, 2, '.', ''), number_format($afterSum, 2, '.', '')));

        return self::SUCCESS;
    }
}
