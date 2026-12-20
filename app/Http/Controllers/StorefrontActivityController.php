<?php

namespace App\Http\Controllers;

use App\Services\BigQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Throwable;

final class StorefrontActivityController extends Controller
{
    // Compute totals before limiting the inbox. Each order has one current state.
    private const SQL = <<<'SQL'
        SELECT activity_id, kind, reference, source, status, product_code, rating,
               amount_minor, currency, matched,
               UNIX_MILLIS(event_at) AS event_ms,
               CAST(UNIX_MICROS(changed_at) AS STRING) AS revision,
               COUNTIF(kind != 'review') OVER () AS checkouts,
               COUNTIF(kind = 'review') OVER () AS reviews,
               ROUND(AVG(rating) OVER (), 1) AS mean_rating,
               COUNTIF(status = 'failed') OVER () AS failed,
               COUNTIF(matched IS FALSE) OVER () AS mismatches,
               COUNTIF(matched IS TRUE) OVER () AS matched_orders,
               COUNTIF(status = 'succeeded') OVER () AS paid,
               SUM(IF(source = 'redhotdealz_live' AND status = 'succeeded'
                      AND currency = 'USD' AND matched IS TRUE, amount_minor, 0)) OVER () AS live_usd,
               SUM(IF(source = 'redhotdealz_test' AND status = 'succeeded'
                      AND currency = 'USD' AND matched IS TRUE, amount_minor, 0)) OVER () AS test_usd
        FROM `moniepoint-continuous-audit.transactions.continuous__audit_storefront__activity`
        ORDER BY changed_at DESC, event_at DESC, activity_id DESC
        LIMIT 50
        SQL;

    public function __invoke(BigQueryService $warehouse): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        try {
            $rows = $warehouse->query(self::SQL, [], 8)['rows'];
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Storefront feed unavailable'], 503, $headers);
        }

        $metrics = ['checkouts', 'reviews', 'mean_rating', 'failed', 'mismatches',
            'matched_orders', 'paid', 'live_usd', 'test_usd'];

        return response()->json([
            'metrics' => Arr::only($rows[0] ?? [], $metrics),
            'items' => array_map(fn (array $row): array => Arr::except($row, $metrics), $rows),
        ], 200, $headers);
    }
}
