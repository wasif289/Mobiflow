<?php
declare(strict_types=1);

namespace App\Shared\Http;

use App\Shared\Domain\Money;
use App\Shared\Exceptions\AppException;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** One engine for every list screen: sort (whitelisted), page size, totals over ALL filtered rows, CSV and Excel (.xlsx) export. */
final class ListResponse
{
    /** Excel rows are built in memory, so keep a ceiling (Excel itself stops at 1,048,576). */
    private const XLSX_MAX_ROWS = 100000;

    public static function m(int|string|null $minor): string
    {
        return Money::ofMinor((int) $minor)->toDecimal();
    }

    public static function like(string $s): string
    {
        return '%' . addcslashes(trim($s), '%_\\') . '%';
    }

    /**
     * @param array<string,string> $sorts  query key => safe SQL expression
     * @param Closure(object):array $row   DB row -> display values (first key must be "id"; it is dropped from CSV)
     * @param Closure(object):array $totals
     */
    public static function make(Builder $base, Request $r, array $sorts, string $default, string $totalsSql,
                                Closure $row, Closure $totals, string $file): Response
    {
        $base = clone $base;
        self::columnFilters($base, $r, $sorts);
        $expr = $sorts[$r->query('sort')] ?? $sorts[$default];
        $dir = $r->query('dir') === 'asc' ? 'ASC' : 'DESC';
        $ordered = (clone $base)->orderByRaw("{$expr} {$dir} NULLS LAST")->orderByRaw('1 DESC');

        $export = $r->query('export');
        if ($export !== null && ! in_array($export, ['csv', 'xlsx'], true)) {
            // never fall through to the JSON page: the browser would save it under a .xlsx / .pdf name
            throw new AppException(422, 'EXPORT_FORMAT', 'This export format is not supported. Use csv or xlsx.', ['export' => ['csv or xlsx']]);
        }

        if ($export === 'xlsx') {
            $head = [];
            $data = [];
            foreach ($ordered->limit(self::XLSX_MAX_ROWS)->cursor() as $rec) {
                $a = $row($rec);
                unset($a['id']);
                $head ?: $head = array_map(fn ($k) => ucfirst(str_replace('_', ' ', (string) $k)), array_keys($a));
                $data[] = array_values($a);
            }
            return response(Xlsx::build($head ?: ['No data'], $data, $file), 200, [
                'Content-Type' => Xlsx::MIME,
                'Content-Disposition' => 'attachment; filename="' . $file . '-' . now()->format('Ymd-His') . '.xlsx"',
            ]);
        }

        if ($export === 'csv') {
            return response()->streamDownload(function () use ($ordered, $row) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Urdu/names correctly
                $head = false;
                foreach ($ordered->cursor() as $rec) {
                    $a = $row($rec);
                    unset($a['id']);
                    $head || fputcsv($out, array_keys($a), ',', '"', '') && $head = true;
                    fputcsv($out, array_values($a), ',', '"', '');
                }
                fclose($out);
            }, $file . '-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $per = in_array((int) $r->query('per_page'), [10, 25, 50, 100], true) ? (int) $r->query('per_page') : 25;
        $page = $ordered->paginate($per);
        $t = DB::query()->fromSub(clone $base, 't')->selectRaw($totalsSql)->first();

        return response()->json([
            'data' => $page->getCollection()->map($row)->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $per],
            'totals' => $totals($t),
        ]);
    }

    /**
     * Inline column filters from the table header: cf[col]=text (contains), cfmin[col] / cfmax[col] (numbers).
     * Only columns in the whitelist map can be filtered, values are always bound. Grouped queries filter with HAVING.
     */
    private static function columnFilters(Builder $q, Request $r, array $columns): void
    {
        $apply = fn (string $sql, array $bind) => empty($q->groups) ? $q->whereRaw($sql, $bind) : $q->havingRaw($sql, $bind);
        foreach ((array) $r->query('cf', []) as $key => $value) {
            if (isset($columns[$key]) && is_string($value) && trim($value) !== '') {
                $apply("({$columns[$key]})::text ILIKE ?", [self::like($value)]);
            }
        }
        foreach (['cfmin' => '>=', 'cfmax' => '<='] as $param => $op) {
            foreach ((array) $r->query($param, []) as $key => $value) {
                if (isset($columns[$key]) && is_numeric($value)) {
                    $apply("({$columns[$key]}) {$op} ?", [(float) $value]);
                }
            }
        }
    }
}
