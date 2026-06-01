<?php

declare(strict_types=1);

namespace DedicatedCart\Admin;

use Throwable;
use WHMCS\Database\Capsule;

/**
 * Aggregates metrics for the admin dashboard straight from the WHMCS + custom
 * tables: revenue, order counts, conversion rate, average order value and
 * abandoned-cart stats.
 */
final class AnalyticsService
{
    /**
     * @return array<string,mixed>
     */
    public function overview(int $days = 30): array
    {
        $since = date('Y-m-d 00:00:00', strtotime("-{$days} days"));

        return [
            'revenue'         => $this->revenue($since),
            'revenue_prefix'  => $this->currencyPrefix(),
            'orders_total'    => $this->orderCount($since),
            'orders_pending'  => $this->orderCount($since, ['Pending']),
            'orders_active'   => $this->orderCount($since, ['Active']),
            'orders_failed'   => $this->orderCount($since, ['Fraud', 'Cancelled']),
            'paid_invoices'   => $this->paidInvoiceCount($since),
            'aov'             => $this->averageOrderValue($since),
            'conversion_rate' => $this->conversionRate(),
            'carts_active'    => $this->cartCount('active'),
            'carts_abandoned' => $this->cartCount('abandoned'),
            'carts_converted' => $this->cartCount('converted'),
            'revenue_series'  => $this->revenueSeries($days),
        ];
    }

    private function revenue(string $since): float
    {
        try {
            return (float) Capsule::table('tblinvoices')
                ->where('status', 'Paid')
                ->where('datepaid', '>=', $since)
                ->sum('total');
        } catch (Throwable $e) {
            return 0.0;
        }
    }

    /**
     * @param array<int,string> $statuses
     */
    private function orderCount(string $since, array $statuses = []): int
    {
        try {
            $q = Capsule::table('tblorders')->where('date', '>=', $since);
            if ($statuses !== []) {
                $q->whereIn('status', $statuses);
            }
            return (int) $q->count();
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function paidInvoiceCount(string $since): int
    {
        try {
            return (int) Capsule::table('tblinvoices')
                ->where('status', 'Paid')
                ->where('datepaid', '>=', $since)
                ->count();
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function averageOrderValue(string $since): float
    {
        $revenue = $this->revenue($since);
        $count = $this->paidInvoiceCount($since);
        return $count > 0 ? round($revenue / $count, 2) : 0.0;
    }

    /**
     * Conversion rate = converted carts / all tracked carts.
     */
    private function conversionRate(): float
    {
        try {
            $total = (int) Capsule::table('custom_cart')->count();
            if ($total === 0) {
                return 0.0;
            }
            $converted = (int) Capsule::table('custom_cart')->where('status', 'converted')->count();
            return round(($converted / $total) * 100, 1);
        } catch (Throwable $e) {
            return 0.0;
        }
    }

    private function cartCount(string $status): int
    {
        try {
            return (int) Capsule::table('custom_cart')->where('status', $status)->count();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Daily paid revenue for the last N days for the dashboard chart.
     *
     * @return array<int,array{date:string,total:float}>
     */
    private function revenueSeries(int $days): array
    {
        $series = [];
        try {
            $since = date('Y-m-d', strtotime("-{$days} days"));
            $rows = Capsule::table('tblinvoices')
                ->where('status', 'Paid')
                ->where('datepaid', '>=', $since . ' 00:00:00')
                ->selectRaw('DATE(datepaid) as d, SUM(total) as t')
                ->groupBy('d')
                ->orderBy('d')
                ->get();
            foreach ($rows as $row) {
                $series[] = ['date' => (string) $row->d, 'total' => (float) $row->t];
            }
        } catch (Throwable $e) {
            // ignore
        }
        return $series;
    }

    private function currencyPrefix(): string
    {
        try {
            $row = Capsule::table('tblcurrencies')->where('default', 1)->first()
                ?? Capsule::table('tblcurrencies')->orderBy('id')->first();
            return $row ? (string) $row->prefix : '';
        } catch (Throwable $e) {
            return '';
        }
    }
}
