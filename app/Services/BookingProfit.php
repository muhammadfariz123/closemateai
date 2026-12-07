<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\FinancialExpense;
use App\Models\StudioPackage;
use Illuminate\Support\Facades\Schema;

class BookingProfit
{
    /**
     * Single source of truth for booking contract total, operational costs,
     * linked expenses, package HPP, net profit, and margin percentage.
     */
    public static function calculate(Booking $booking, ?float $overrideGross = null): array
    {
        $qty = max(1, (int) ($booking->package_qty ?: 1));
        $gross = $overrideGross !== null
            ? max(0.0, $overrideGross)
            : StudioHelper::getBookingContractTotal($booking);

        $opsCost = (float) ($booking->total_operational_cost ?: 0);
        if ($opsCost <= 0 && is_array($booking->operational_costs) && !empty($booking->operational_costs)) {
            foreach ($booking->operational_costs as $item) {
                $opsCost += ((float) ($item['price'] ?? 0)) * max(1, (float) ($item['qty'] ?? 1));
            }
        }

        $linkedExpenses = 0.0;
        if (!empty($booking->id) && Schema::hasTable('financial_expenses')) {
            $linkedExpenses = (float) FinancialExpense::where('user_id', $booking->user_id)
                ->where('booking_id', $booking->id)
                ->sum('amount');
        }

        $packageHpp = 0.0;
        if ($opsCost <= 0 && !empty($booking->package_name) && Schema::hasTable('studio_packages')) {
            $pkg = StudioPackage::where('user_id', $booking->user_id)
                ->whereRaw('LOWER(name) = ?', [strtolower(trim($booking->package_name))])
                ->first();
            if ($pkg && $pkg->hpp_total > 0) {
                $packageHpp = (float) $pkg->hpp_total * $qty;
            }
        }

        $totalCost = $opsCost + $linkedExpenses + $packageHpp;
        $netProfit = $gross - $totalCost;
        $marginPct = $gross > 0 ? round(($netProfit / $gross) * 100, 1) : 0.0;

        return [
            'gross' => $gross,
            'ops_cost' => $opsCost,
            'linked_expenses' => $linkedExpenses,
            'package_hpp' => $packageHpp,
            'total_cost' => $totalCost,
            'net_profit' => $netProfit,
            'margin_pct' => $marginPct,
        ];
    }
}
