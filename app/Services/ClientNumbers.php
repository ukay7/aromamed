<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Hands out client numbers. The first client gets the clinic's first number (clinic.first_client_number) and
 * every client after that the next one, across all locations. A number is never given twice, also after its
 * client is deleted.
 *
 * The next free number waits in the one row of client_number_counter. Taking a number locks that row until
 * the surrounding transaction ends: two clients added at the same moment cannot get the same number, and a
 * number taken by a transaction that fails goes back, so the numbers stay in a row.
 */
class ClientNumbers
{
    /** Takes the next $count numbers in a row and returns the first of them. */
    public function take(int $count = 1): int
    {
        return DB::transaction(function () use ($count): int {
            $first = $this->waiting();
            $this->moveTo($first + $count);

            return $first;
        });
    }

    /**
     * Gives each new client row its number, as the row is added to the client list.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function number(array $rows): array
    {
        $next = $this->take(count($rows));
        foreach ($rows as $index => $row) {
            $rows[$index]['client_number'] = $next++;
        }

        return $rows;
    }

    /**
     * Gives every client that has no number yet the next ones, oldest client first. Safe to run again:
     * a client who has a number keeps it.
     *
     * @return array{given: int, first: ?int, last: ?int}
     */
    public function fillMissing(): array
    {
        return DB::transaction(function (): array {
            $next = $first = $this->waiting();
            foreach (DB::table('clients')->whereNull('client_number')->orderBy('id')->pluck('id') as $id) {
                $next += DB::table('clients')->where('id', $id)->whereNull('client_number')->update(['client_number' => $next]);
            }
            $this->moveTo($next);

            return ['given' => $next - $first, 'first' => $next > $first ? $first : null, 'last' => $next > $first ? $next - 1 : null];
        }, 3);
    }

    /** The number the next new client gets, to show it. Only take() hands a number out. */
    public function upcoming(): int
    {
        return $this->after((int) DB::table('client_number_counter')->where('id', 1)->value('next_number'));
    }

    /** The next free number, with the counter held until the transaction ends. */
    private function waiting(): int
    {
        return $this->after((int) DB::table('client_number_counter')->where('id', 1)->lockForUpdate()->value('next_number'));
    }

    /** A counter that is missing or behind (a fresh start, a restored client list) picks up after the highest number in use. */
    private function after(int $counter): int
    {
        return max($counter, (int) config('clinic.first_client_number'), (int) DB::table('clients')->max('client_number') + 1);
    }

    private function moveTo(int $next): void
    {
        DB::table('client_number_counter')->upsert([['id' => 1, 'next_number' => $next]], ['id'], ['next_number']);
    }
}
