<?php

namespace App\Features\Audit;

use App\Common\ListQuery;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Storage of the audit entries. It only ever inserts and reads: there is no update or delete. */
class AuditRepository
{
    public function inTransaction(): bool
    {
        return DB::transactionLevel() > 0;
    }

    public function insert(string $id, string $occurredAt, ?string $actorId, string $action, string $entityType, string $entityId, string $changesJson): void
    {
        DB::table('audit_entries')->insert([
            'id' => $id, 'occurred_at' => $occurredAt, 'actor_id' => $actorId, 'action' => $action,
            'entity_type' => $entityType, 'entity_id' => $entityId, 'changes' => $changesJson,
        ]);
    }

    public function find(string $id): ?stdClass
    {
        return DB::table('audit_entries')->where('id', $id)->first();
    }

    /**
     * @param  array<string, string>  $equals  column => required value
     * @return array{0: list<stdClass>, 1: int} the rows of the page and the total that match
     */
    public function search(array $equals, ?string $from, ?string $to, ListQuery $list): array
    {
        $query = DB::table('audit_entries');
        foreach ($equals as $column => $value) {
            $query->where($column, $value);
        }
        if ($from !== null) {
            $query->where('occurred_at', '>=', $from);
        }
        if ($to !== null) {
            $query->where('occurred_at', '<=', $to);
        }
        $total = $query->count();
        $list->paginate($query);

        return [array_values($query->get()->all()), $total];
    }
}
