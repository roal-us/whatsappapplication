<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Server-side half of the DataTables protocol, restricted to whitelisted columns. */
class DataTable
{
    /**
     * @param  list<string>  $searchable  Database columns covered by the global search.
     * @param  array<string, string>  $sortable  Client column name => database column.
     */
    public static function respond(Request $request, Builder $query, array $searchable, array $sortable, Closure $row): JsonResponse
    {
        $total = (clone $query)->toBase()->getCountForPagination();
        $search = trim((string) $request->input('search.value'));

        if ($search !== '' && $searchable !== []) {
            $term = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $query) use ($searchable, $term): void {
                foreach ($searchable as $column) {
                    $query->orWhere($column, 'like', $term);
                }
            });
        }

        $filtered = $search === '' ? $total : (clone $query)->toBase()->getCountForPagination();
        $orderName = $request->input('columns.'.$request->integer('order.0.column').'.data');

        if ($request->has('order.0') && isset($sortable[$orderName])) {
            $query->reorder($sortable[$orderName], $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc');
        }

        $key = $query->getModel()->getQualifiedKeyName();
        $length = min(max($request->integer('length', 25), 1), 100);

        return response()->json([
            'draw' => $request->integer('draw'),
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $query->orderByDesc($key)->offset(max($request->integer('start'), 0))->limit($length)->get()->map($row)->values(),
        ]);
    }
}
