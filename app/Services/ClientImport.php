<?php

namespace App\Services;

use App\Models\User;
use App\Services\BranchDB as DB;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Loads a contacts sheet (the CSV that Google Contacts exports) into the client list in two steps: the rows
 * are first kept aside to be looked at, and only then added. Clients already on file are never changed.
 */
class ClientImport
{
    public const MAX_ROWS = 5000;

    /** Sheet heading, in lower case, to the client field that keeps it. */
    private const HEADINGS = [
        'first name' => 'first_name', 'middle name' => 'middle_name', 'last name' => 'last_name',
        'phonetic first name' => 'phonetic_first_name', 'phonetic middle name' => 'phonetic_middle_name', 'phonetic last name' => 'phonetic_last_name',
        'name prefix' => 'name_prefix', 'name suffix' => 'name_suffix', 'nickname' => 'nickname', 'file as' => 'file_as',
        'organization name' => 'organization_name', 'organization title' => 'organization_title', 'organization department' => 'organization_department',
        'birthday' => 'birth_date', 'notes' => 'notes', 'photo' => 'photo_url', 'labels' => 'labels',
        'phone 1 - label' => 'phone_type', 'phone 1 - value' => 'phone', 'phone 2 - label' => 'phone_2_type', 'phone 2 - value' => 'phone_2',
        'e-mail 1 - value' => 'email', 'email 1 - value' => 'email', 'address 1 - formatted' => 'address',
        'name' => 'name', 'full name' => 'name', 'phone' => 'phone', 'phone 2' => 'phone_2', 'email' => 'email', 'address' => 'address',
    ];

    /** Fields kept in a text column; every other one holds 255 characters. */
    private const LONG = ['notes' => 20000, 'address' => 20000, 'labels' => 5000, 'photo_url' => 2000, 'other_details' => 20000];

    /** Every client column an import fills. */
    private const COLUMNS = [
        'name', 'first_name', 'middle_name', 'last_name', 'phonetic_first_name', 'phonetic_middle_name', 'phonetic_last_name',
        'name_prefix', 'name_suffix', 'nickname', 'file_as', 'organization_name', 'organization_title', 'organization_department',
        'birth_date', 'notes', 'photo_url', 'labels', 'phone_type', 'phone', 'phone_2_type', 'phone_2', 'email', 'address', 'other_details',
    ];

    /** Reads the sheet and keeps its rows aside. Nothing is added to the client list yet. */
    public function stage(UploadedFile $file, ?User $user): int
    {
        ['columns' => $columns, 'rows' => $rows] = $this->preview($file);

        return DB::transaction(function () use ($file, $user, $columns, $rows): int {
            $id = DB::table('client_imports')->insertGetId([
                'user_id' => $user?->id, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'status' => 'waiting',
                'columns' => json_encode($columns), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('client_import_rows')->insert(array_map(fn (array $row): array => [
                    'client_import_id' => $id, 'line' => $row['line'], 'data' => json_encode($row['data'], JSON_INVALID_UTF8_SUBSTITUTE),
                    'state' => $row['state'], 'note' => $row['note'] ?: null,
                ], $chunk));
            }

            return $id;
        });
    }

    /**
     * Reads the sheet and says, for every row, whether it is new, already a client or not usable. Saves nothing.
     *
     * @return array{columns: list<array{heading: string, field: ?string}>, rows: list<array{line: int, data: array<string, string>, state: string, note: string}>}
     */
    public function preview(UploadedFile $file): array
    {
        [$headings, $lines] = $this->read($file);
        $columns = array_map(fn (string $heading): array => ['heading' => $heading, 'field' => self::HEADINGS[mb_strtolower($heading)] ?? null], $headings);
        $fields = array_filter(array_column($columns, 'field'));
        if (! array_intersect($fields, ['name', 'first_name', 'last_name', 'phone', 'email'])) {
            throw ValidationException::withMessages(['file' => 'This does not look like a contacts sheet. The first line needs headings such as First Name, Last Name and Phone 1 - Value.']);
        }
        $rows = [];
        foreach ($lines as $line => $values) {
            [$data, $problems, $warnings] = $this->client($columns, $values);
            $rows[] = ['line' => $line, 'data' => $data, 'problem' => implode(' ', $problems), 'warning' => implode(' ', $warnings)];
        }
        if (! $rows) {
            throw ValidationException::withMessages(['file' => 'The sheet has headings but no clients under them.']);
        }

        return ['columns' => $columns, 'rows' => $this->sort($rows)];
    }

    /**
     * Adds the new rows of a waiting sheet to the client list. The list is checked again first, because
     * someone may have been added since the sheet was uploaded.
     */
    public function add(int $id): int
    {
        return DB::transaction(function () use ($id): int {
            $import = DB::table('client_imports')->lockForUpdate()->find($id);
            abort_unless($import, 404);
            if ($import->status !== 'waiting') {
                throw ValidationException::withMessages(['import' => 'This sheet has already been added.']);
            }
            $stored = DB::table('client_import_rows')->where('client_import_id', $id)->orderBy('line')->get();
            $rows = $this->sort($stored->map(fn (object $row): array => [
                'id' => $row->id, 'line' => $row->line, 'data' => json_decode($row->data, true),
                'problem' => $row->state === 'problem' ? (string) $row->note : '', 'warning' => $row->state === 'new' ? (string) $row->note : '',
            ])->all());
            $new = [];
            foreach ($rows as $index => $row) {
                if ($row['state'] !== $stored[$index]->state) {
                    DB::table('client_import_rows')->where('id', $row['id'])->update(['state' => $row['state'], 'note' => $row['note'] ?: null]);
                }
                if ($row['state'] === 'new') {
                    $new[] = array_merge(array_fill_keys(self::COLUMNS, null), $row['data'], [
                        'status' => 'active', 'marketing_consent' => false, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
            if (! $new) {
                throw ValidationException::withMessages(['import' => 'There is no new client to add from this sheet.']);
            }
            foreach (array_chunk($new, 250) as $chunk) {
                DB::table('clients')->insert($chunk);
            }
            DB::table('client_imports')->where('id', $id)->update(['status' => 'added', 'added' => count($new), 'updated_at' => now()]);

            return count($new);
        }, 3);
    }

    /**
     * Marks each row as new, already a client, or not usable. A client is the same when the email matches,
     * or the phone and first name do; family members who share a phone stay separate people.
     *
     * @param  list<array{data: array<string, string>, problem: string, warning: string, line: int}>  $rows
     * @return list<array<string, mixed>>
     */
    private function sort(array $rows): array
    {
        $known = ['email' => [], 'phone' => [], 'name' => [], 'number' => []];
        foreach (DB::table('clients')->select('id', 'name', 'email', 'phone', 'phone_2')->lazyById(1000, 'id') as $client) {
            $this->remember($known, (array) $client, $client->name.' is already a client.', $client->name);
        }
        foreach ($rows as &$row) {
            $data = $row['data'];
            if ($row['problem'] !== '') {
                $row['state'] = 'problem';
                $row['note'] = $row['problem'];

                continue;
            }
            $match = null;
            foreach ($this->keys($data) as [$kind, $key]) {
                if (isset($known[$kind][$key])) {
                    $match = $known[$kind][$key];
                    break;
                }
            }
            if ($match !== null) {
                $row['state'] = 'duplicate';
                $row['note'] = $match;

                continue;
            }
            $shared = null;
            foreach ($this->numbers($data) as $number) {
                $shared ??= $known['number'][$number] ?? null;
            }
            $row['state'] = 'new';
            $row['note'] = trim($row['warning'].($shared !== null && ! str_contains($row['warning'], 'Same phone as') ? ' Same phone as '.$shared.'.' : ''));
            $this->remember($known, $data, 'Same person as line '.$row['line'].' of this sheet.', $data['name']);
        }

        return $rows;
    }

    /**
     * @param  array<string, array<string, string>>  $known
     * @param  array<string, mixed>  $client
     */
    private function remember(array &$known, array $client, string $reason, string $name): void
    {
        foreach ($this->keys($client) as [$kind, $key]) {
            $known[$kind][$key] ??= $reason;
        }
        foreach ($this->numbers($client) as $number) {
            $known['number'][$number] ??= $name;
        }
    }

    /**
     * What makes a client the same person. A name alone only counts when there is no phone or email.
     *
     * @param  array<string, mixed>  $client
     * @return list<array{0: string, 1: string}>
     */
    private function keys(array $client): array
    {
        $keys = [];
        $name = mb_strtolower(trim((string) ($client['name'] ?? '')));
        $email = mb_strtolower(trim((string) ($client['email'] ?? '')));
        if ($email !== '') {
            $keys[] = ['email', $email];
        }
        foreach ($this->numbers($client) as $number) {
            $keys[] = ['phone', $number.'|'.CustomerAccounts::firstName($name)];
        }
        if (! $keys) {
            $keys[] = ['name', $name];
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $client
     * @return list<string>
     */
    private function numbers(array $client): array
    {
        return array_values(array_filter(array_map(fn (string $field): ?string => CustomerAccounts::phoneKey($client[$field] ?? null), ['phone', 'phone_2'])));
    }

    /**
     * One row of the sheet as client fields. A problem keeps the row out; a warning is only shown.
     *
     * @param  list<array{heading: string, field: ?string}>  $columns
     * @param  list<string>  $values
     * @return array{0: array<string, string>, 1: list<string>, 2: list<string>}
     */
    private function client(array $columns, array $values): array
    {
        $data = [];
        $other = [];
        $problems = [];
        $warnings = [];
        foreach ($columns as $index => ['heading' => $heading, 'field' => $field]) {
            $value = trim($values[$index] ?? '');
            if ($value === '') {
                continue;
            }
            // Google puts several values of one kind in a single cell, separated by " ::: ".
            $parts = array_values(array_filter(array_map('trim', explode(':::', $value)), fn (string $part): bool => $part !== ''));
            if ($field === null || isset($data[$field])) {
                $other[] = $heading.': '.implode(', ', $parts);
            } elseif (in_array($field, ['phone', 'phone_2', 'email'], true)) {
                $data[$field] = array_shift($parts) ?? '';
                foreach ($parts as $extra) {
                    if ($field === 'phone' && ! isset($data['phone_2'])) {
                        $data['phone_2'] = $extra;
                    } else {
                        $other[] = $heading.': '.$extra;
                    }
                }
            } else {
                $data[$field] = implode(', ', $parts);
            }
        }
        foreach (['phone', 'phone_2'] as $field) {
            if (preg_match('/^\+?\d+(\.\d+)?e\+?\d+$/i', $data[$field] ?? '')) {
                $problems[] = 'The phone number is damaged ('.$data[$field].'). Excel does this; export the sheet again.';
            } elseif (isset($data[$field]) && CustomerAccounts::phoneKey($data[$field]) === null) {
                $warnings[] = 'The phone number looks too short.';
            }
        }
        if (isset($data['email']) && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $warnings[] = 'The email is not valid, so it is kept under Other details.';
            $other[] = 'Email as written: '.$data['email'];
            unset($data['email']);
        }
        if (isset($data['birth_date'])) {
            $date = $this->date($data['birth_date']);
            if ($date === null) {
                $warnings[] = 'The birthday has no full date, so it is kept under Other details.';
                $other[] = 'Birthday as written: '.$data['birth_date'];
                unset($data['birth_date']);
            } else {
                $data['birth_date'] = $date;
            }
        }
        $join = fn (array $fields): string => trim(implode(' ', array_filter(array_map(fn (string $field): string => $data[$field] ?? '', $fields), fn (string $part): bool => $part !== '')));
        $name = ($data['name'] ?? '') ?: $join(['first_name', 'middle_name', 'last_name']);
        $name = $name ?: ($data['file_as'] ?? '') ?: ($data['nickname'] ?? '') ?: ($data['organization_name'] ?? '');
        if ($name === '') {
            $problems[] = 'This row has no name.';
        }
        $data['name'] = $name;
        if ($other) {
            $data['other_details'] = implode("\n", $other);
        }
        foreach ($data as $field => $value) {
            $limit = self::LONG[$field] ?? 255;
            if (mb_strlen($value) > $limit) {
                $data[$field] = mb_substr($value, 0, $limit);
                $warnings[] = 'A very long value was shortened.';
            }
        }

        return [$data, $problems, array_values(array_unique($warnings))];
    }

    /** A full date as Y-m-d, or null. Accepts 1990-05-14, and 5/14/1990 as a spreadsheet writes it. */
    private function date(string $value): ?string
    {
        if (preg_match('#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $value, $part)) {
            [, $year, $month, $day] = $part;
        } elseif (preg_match('#^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$#', $value, $part)) {
            [, $month, $day, $year] = $part;
            if ((int) $month > 12) {
                [$month, $day] = [$day, $month];
            }
        } else {
            return null;
        }
        if (! checkdate((int) $month, (int) $day, (int) $year) || (int) $year < 1900) {
            return null;
        }
        $date = CarbonImmutable::create((int) $year, (int) $month, (int) $day);

        return $date->isFuture() ? null : $date->toDateString();
    }

    /**
     * The sheet's headings and its rows, keyed by line number. Empty lines are left out.
     *
     * @return array{0: list<string>, 1: array<int, list<string>>}
     */
    private function read(UploadedFile $file): array
    {
        $text = (string) file_get_contents($file->getRealPath());
        if (str_starts_with($text, "PK\x03\x04")) {
            throw ValidationException::withMessages(['file' => 'This is an Excel workbook. Save it as CSV first, then upload that file.']);
        }
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        } elseif (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $text = preg_replace('/^\x{FEFF}/u', '', $text);
        $first = strtok($text, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $mark): int => substr_count($first, $mark))->first();

        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $text);
        rewind($stream);
        $headings = array_map(fn (?string $heading): string => trim((string) $heading), fgetcsv($stream, null, $delimiter, '"', '') ?: []);
        $rows = [];
        $line = 1;
        while (($values = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            $values = array_map(fn (?string $value): string => (string) $value, $values);
            if (trim(implode('', $values)) === '') {
                continue;
            }
            $rows[$line] = $values;
            if (count($rows) > self::MAX_ROWS) {
                fclose($stream);
                throw ValidationException::withMessages(['file' => 'The sheet has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.']);
            }
        }
        fclose($stream);

        return [$headings, $rows];
    }
}
