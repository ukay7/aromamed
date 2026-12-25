<?php

namespace App\Console\Commands;

use App\Services\BranchContext;
use App\Services\ClientImport;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The client sheet upload from the server's command line. It follows the same rules as Clients → Import clients:
 * the same columns, the same skipped rows, and clients already on file are left as they are.
 */
class ImportClients extends Command
{
    protected $signature = 'clinic:import-clients {file : Path to the CSV sheet} {branch? : Location slug; not needed when there is only one} {--force : Add the clients (without it, only a preview is shown)}';

    protected $description = 'Add the clients of a CSV sheet to one location; clients already on file are skipped, so it is safe to run again';

    public function handle(ClientImport $imports, BranchContext $context): int
    {
        $path = (string) $this->argument('file');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('There is no readable file at '.$path);

            return self::FAILURE;
        }
        $branches = DB::table('branches')->where('active', true)->orderBy('id')->get();
        $slug = $this->argument('branch');
        $branch = $slug ? $branches->firstWhere('slug', $slug) : ($branches->count() === 1 ? $branches->first() : null);
        if (! $branch) {
            $this->error(($slug ? 'No location with slug "'.$slug.'".' : 'There is more than one location, so say which one gets the clients.').' Locations: '.$branches->pluck('slug')->implode(', '));

            return self::FAILURE;
        }
        $context->setBranch($branch);
        $sheet = new UploadedFile($path, basename($path), test: true);

        try {
            $rows = collect($imports->preview($sheet)['rows']);
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $new = $rows->where('state', 'new');
        $problems = $rows->where('state', 'problem');

        $this->line('Location: '.$branch->name.' ('.$branch->slug.')');
        $this->table(['Sheet', 'Rows'], [
            ['Rows in the sheet', $rows->count()],
            ['New clients', $new->count()],
            ['Already on file, left as they are', $rows->where('state', 'duplicate')->count()],
            ['Cannot be added', $problems->count()],
            ['New clients without an email', $new->filter(fn (array $row): bool => ($row['data']['email'] ?? '') === '')->count()],
        ]);
        if ($problems->isNotEmpty()) {
            $this->warn('These rows are left out. Correct them in the sheet and run again, or add them by hand:');
            $this->table(['Line', 'Name', 'Why'], $problems->map(fn (array $row): array => [$row['line'], $row['data']['name'] ?: '(no name)', $row['note']])->values()->all());
        }
        if ($new->isEmpty()) {
            $this->info('There is no new client to add.');

            return self::SUCCESS;
        }
        if (! $this->option('force')) {
            $this->warn('Preview only. Nothing was added. Run again with --force to add them.');

            return self::SUCCESS;
        }

        $added = DB::transaction(function () use ($imports, $sheet, $branch): int {
            $id = $imports->stage($sheet, null);
            $added = $imports->add($id);
            DB::table('audit_logs')->insert(['branch_id' => $branch->id, 'user_id' => null, 'action' => 'imported', 'entity' => 'clients', 'entity_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

            return $added;
        });
        $this->info('Added '.number_format($added).($added === 1 ? ' client' : ' clients').' to '.$branch->name.'.');

        return self::SUCCESS;
    }
}
