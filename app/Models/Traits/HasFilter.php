<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

trait HasFilter
{

    public function scopeFilter(Builder $query): Builder
    {
        $request = request();

        $this->applyLimit($query, $request);
        $this->applySort($query, $request);
        $this->applyColumnFilters($query, $request);
        $this->applyDateFilters($query, $request);
        $this->applyCustomFilters($query, $request);

        return $query;
    }

    protected function applyLimit(Builder $query, $request): Builder
    {
        if ($request->has('limit') && is_numeric($request->limit) && isset($this->filterLimit)) {
            $this->perPage = min((int) $request->limit, $this->filterLimit);
        }
        return $query;
    }


    protected function applySort(Builder $query, $request): Builder
    {
        if ($request->has('sort_key') && isset($this->filterSort) && in_array($request->sort_key, $this->filterSort)) {
            $direction = in_array($request->sort_type, ['asc', 'desc']) ? $request->sort_type : 'asc';
            $query->orderBy($request->sort_key, $direction);
        }
        return $query;
    }


    protected function applyColumnFilters(Builder $query, $request): Builder
    {
        if (!empty($this->filterCols)) {
            foreach ($this->filterCols as $column) {
                if ($request->has($column)) {
                    $values = explode(',', $request->$column);
                    $query->whereIn($this->getTable() . '.' . $column, $values);
                }
            }
        }
        return $query;
    }

    protected function applyDateFilters(Builder $query, $request): Builder
    {
        if (!empty($this->filterDates)) {
            foreach ($this->filterDates as $input => $column) {
                if ($request->has($input)) {
                    $date = $request->$input;
                    if (is_array($date)) {
                        $query->whereBetween(DB::raw("DATE({$this->getTable()}.{$column})"), [$date['start'], $date['end']]);
                    } else {
                        $query->whereDate($this->getTable() . '.' . $column, $date);
                    }
                }
            }
        }
        return $query;
    }


    protected function applyCustomFilters(Builder $query, $request): Builder
    {
        if (!empty($this->filterCustom)) {
            foreach ($this->filterCustom as $name => $handler) {
                if ($request->has($name)) {
                    $handler($query, $request->get($name));
                }
            }
        }
        return $query;
    }
}