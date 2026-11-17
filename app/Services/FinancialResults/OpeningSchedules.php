<?php

namespace App\Services\FinancialResults;

use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the payment schedules of the opening balances
//  Location: app/Services/FinancialResults/OpeningSchedules.php
//
//  An opening balance with a schedule (the customer portfolio and its collections, the bank loans that fund it, the
//  long-term investments, other long-term assets, right-of-use assets, other debtors and creditors, other long-term
//  liabilities, long-term bank loans) cannot pay out more than its amount. The balance sheet stopped each balance at
//  0 while the cash flow kept paying or collecting the schedule, so a schedule larger than its balance put the balance
//  sheet out by the difference: a portfolio of 610,340,357.67 with collections of 620,573,969 → 10,233,611.
//   • A save is refused, as Vero refuses it (OpeningBalancesController::checkSettlementsOrPrincipleValidation).
//   • A balance saved before is read with its schedule stopped at the amount (each month pays what is left), so the
//     cash flow, the balance sheet, the ECL and the corridor effect read the same payments.
// ══════════════════════════════════════════════════════════════════
final class OpeningSchedules
{
    /** column (as saved) => [label, schedule key]: a list of items, each with an `amount` and its schedule */
    private const ITEM_LISTS = [
        'lt_investments'       => ['Long-term investment', 'settlement_schedule'],
        'other_lt_assets'      => ['Other long-term asset', 'settlement_schedule'],
        'rou_assets'           => ['Right-of-use asset', 'settlement_schedule'],
        'other_debtors'        => ['Other debtor', 'settlement_schedule'],
        'other_creditors'      => ['Other creditor', 'settlement_schedule'],
        'other_lt_liabilities' => ['Other long-term liability', 'settlement_schedule'],
        'lt_bank_loans'        => ['Long-term bank loan', 'installment_schedule'],
    ];

    /** A rounding cent per payment is not refused. */
    private const TOLERANCE = 1.0;

    /**
     * Refuses an opening balance whose schedule pays out more than its amount (the request as the page posts it:
     * `portfolio`, `liabilities`, the item lists).
     *
     * @throws ValidationException e.g. "Performing portfolio: the collections (620,573,969) are more than the amount (610,340,358)."
     */
    public static function rejectOverdrawn(array $input): void
    {
        foreach (['performing' => 'Performing portfolio', 'non_performing' => 'Non-performing portfolio'] as $bucket => $label) {
            $item = (array) (($input['portfolio'] ?? [])[$bucket] ?? []);
            self::check('portfolio', $label, (float) ($item['amount'] ?? 0), (array) ($item['principal_schedule'] ?? []));
        }
        $liabilities = (array) ($input['liabilities'] ?? []);
        self::check('liabilities', 'Portfolio loans', (float) ($liabilities['portfolio_loans_amount'] ?? 0), (array) ($liabilities['portfolio_loans_principal_schedule'] ?? []));
        foreach (self::ITEM_LISTS as $field => [$label, $scheduleKey]) {
            foreach (array_values((array) ($input[$field] ?? [])) as $i => $item) {
                $item = (array) $item;
                self::check($field, $label.' '.($i + 1), (float) ($item['amount'] ?? 0), (array) ($item[$scheduleKey] ?? []));
            }
        }
    }

    /**
     * The saved opening balances with every schedule stopped at its amount (a copy; null stays null).
     */
    public static function capped(?object $ob): ?object
    {
        if ($ob === null) {
            return null;
        }
        $ob = clone $ob;

        $portfolio = self::decode($ob->portfolio ?? null);
        foreach (['performing', 'non_performing'] as $bucket) {
            if (is_array($portfolio[$bucket] ?? null)) {
                $portfolio[$bucket]['principal_schedule'] = self::cap((array) ($portfolio[$bucket]['principal_schedule'] ?? []), (float) ($portfolio[$bucket]['amount'] ?? 0));
            }
        }
        $ob->portfolio = json_encode($portfolio);

        $liabilities = self::decode($ob->liabilities_data ?? null);
        if (isset($liabilities['portfolio_loans_principal_schedule'])) {
            $liabilities['portfolio_loans_principal_schedule'] = self::cap((array) $liabilities['portfolio_loans_principal_schedule'], (float) ($liabilities['portfolio_loans_amount'] ?? 0));
        }
        $ob->liabilities_data = json_encode($liabilities);

        foreach (self::ITEM_LISTS as $field => [, $scheduleKey]) {
            $items = self::decode($ob->{$field} ?? null);
            foreach ($items as $i => $item) {
                if (is_array($item) && isset($item[$scheduleKey])) {
                    $items[$i][$scheduleKey] = self::cap((array) $item[$scheduleKey], (float) ($item['amount'] ?? 0));
                }
            }
            $ob->{$field} = json_encode($items);
        }

        return $ob;
    }

    /**
     * The schedule in month order, each payment no more than what is left of $amount ([{month: 'YYYY-MM', amount}]).
     * A negative entry (a correction) adds to what is left. Example: 100 with 60, 30, 30 → 60, 30, 10.
     *
     * @param list<array{month?: string, amount?: mixed}> $slots
     * @return list<array{month: string, amount: float}>
     */
    public static function cap(array $slots, float $amount): array
    {
        $slots = array_values(array_filter($slots, fn ($s) => is_array($s) && ! empty($s['month'])));
        usort($slots, fn ($a, $b) => strcmp(self::monthKey((string) $a['month']), self::monthKey((string) $b['month'])));
        $left = $amount;
        $out = [];
        foreach ($slots as $slot) {
            $pay = (float) ($slot['amount'] ?? 0);
            if ($pay > 0) {
                $pay = max(0.0, min($pay, $left));
            }
            $left -= $pay;
            $out[] = array_merge($slot, ['amount' => $pay]);
        }

        return $out;
    }

    /** 'YYYY-MM' of a schedule month, saved as 'YYYY-MM' or in the older 'Jan 2025' form (for the order only). */
    private static function monthKey(string $month): string
    {
        if (preg_match('/^\d{4}-\d{2}/', $month)) {
            return substr($month, 0, 7);
        }
        $time = strtotime('1 '.$month);

        return $time === false ? $month : date('Y-m', $time);
    }

    private static function check(string $field, string $label, float $amount, array $schedule): void
    {
        $total = array_sum(array_map(fn ($s) => (float) (((array) $s)['amount'] ?? 0), $schedule));
        if ($total > $amount + self::TOLERANCE) {
            throw ValidationException::withMessages([
                $field => sprintf('%s: the payments (%s) are more than the amount (%s).', $label, number_format($total), number_format($amount)),
            ]);
        }
    }

    private static function decode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return is_string($value) && $value !== '' ? (array) (json_decode($value, true) ?? []) : [];
    }
}
