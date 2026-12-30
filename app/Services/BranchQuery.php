<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;

class BranchQuery extends Builder
{
    public ?string $branchTable = null;

    /** Marks new rows with the current location. A new client also gets the next client number, whichever screen adds them. */
    private function stamp(array $values): array
    {
        if (! $this->branchTable || ! $values) { return $values; }
        $id = app(BranchContext::class)->requireBranch();
        $many = isset($values[0]) && is_array($values[0]);
        $rows = array_map(function (array $row) use ($id): array { $row['branch_id']=$id; return $row; }, $many ? $values : [$values]);
        if ($this->branchTable === 'clients') { $rows = app(ClientNumbers::class)->number($rows); }
        return $many ? $rows : $rows[0];
    }

    public function insert(array $values): bool { return parent::insert($this->stamp($values)); }
    public function insertGetId(array $values, $sequence = null): int { return parent::insertGetId($this->stamp($values),$sequence); }
    public function insertOrIgnore(array $values): int { return parent::insertOrIgnore($this->stamp($values)); }
    public function update(array $values): int
    {
        if ($this->branchTable) { app(BranchContext::class)->requireBranch(); unset($values['branch_id']); }
        return parent::update($values);
    }
    public function delete($id = null): int
    {
        if ($this->branchTable) { app(BranchContext::class)->requireBranch(); }
        return parent::delete($id);
    }
}
