<?php

namespace App\Domain\Audit\Support;

use App\Domain\Audit\Exceptions\AuditLogIsAppendOnly;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Query builder for append-only tables (audit_logs, status_transitions): every bulk change is
 * refused, so a query such as AuditLogs::forCurrentBusiness()->delete() throws instead of
 * removing history. Single-record updates and deletes are refused by the models themselves.
 * Raw queries on these tables, and dropping to the base query builder (toBase(), getQuery())
 * outside the Audit module, are forbidden by the architecture tests. Database-level enforcement
 * (triggers or revoked UPDATE/DELETE privileges) is a separate infrastructure decision.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class AppendOnlyBuilder extends Builder
{
    public function update(array $values)
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }

    public function delete()
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }

    public function forceDelete()
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }

    /**
     * @param  array<int, string>|string|null  $column
     */
    public function touch($column = null)
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }

    public function truncate(): never
    {
        throw AuditLogIsAppendOnly::make($this->model->getTable());
    }
}
