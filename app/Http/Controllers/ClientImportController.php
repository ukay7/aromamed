<?php

namespace App\Http\Controllers;

use App\Services\BranchDB as DB;
use App\Services\ClientImport;
use App\Services\ClinicAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The client sheet upload: keep it aside, show it, then add it or throw it away. */
class ClientImportController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private ClinicAccess $access, private ClientImport $imports) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorizeImport($request);

        return response()->json(DB::table('client_imports')->orderByRaw("status = 'waiting' desc")->orderByDesc('id')->limit(10)->get()
            ->map(fn (object $import): array => $this->summary($import)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeImport($request);
        $request->validate(['file' => 'required|file|max:2048|extensions:csv,txt,tsv'], [
            'file.required' => 'Choose the contacts sheet first.',
            'file.max' => 'The sheet is larger than 2 MB. Split it into smaller files.',
            'file.extensions' => 'Upload a CSV file. From Excel, use “Save As” and choose CSV.',
        ]);
        $id = $this->imports->stage($request->file('file'), $request->user());

        return response()->json(['id' => $id, 'message' => 'Sheet uploaded. Check it below before adding.']);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->authorizeImport($request);
        $request->validate(['state' => 'nullable|in:new,duplicate,problem', 'page' => 'nullable|integer|min:1']);
        $import = DB::table('client_imports')->find($id);
        abort_unless($import, 404);
        $columns = json_decode($import->columns, true);
        $filled = array_fill(0, count($columns), 0);
        foreach (DB::table('client_import_rows')->where('client_import_id', $id)->pluck('data') as $json) {
            $data = json_decode($json, true);
            foreach ($columns as $index => $column) {
                $filled[$index] += $column['field'] !== null
                    ? (int) (($data[$column['field']] ?? '') !== '')
                    : (int) str_contains("\n".($data['other_details'] ?? ''), "\n".$column['heading'].': ');
            }
        }
        $page = DB::table('client_import_rows')->where('client_import_id', $id)
            ->when($request->input('state'), fn ($query, string $state) => $query->where('state', $state))
            ->orderBy('line')->paginate(self::PER_PAGE);

        return response()->json($this->summary($import) + [
            'columns' => array_map(fn (array $column, int $count): array => $column + ['filled' => $count], $columns, $filled),
            'rows' => collect($page->items())->map(fn (object $row): array => ['line' => $row->line, 'state' => $row->state, 'note' => $row->note, 'data' => json_decode($row->data, true)]),
            'page' => $page->currentPage(), 'last_page' => $page->lastPage(),
        ]);
    }

    public function add(Request $request, int $id): JsonResponse
    {
        $this->authorizeImport($request);
        $added = $this->imports->add($id);
        $this->access->audit($request->user(), 'imported', 'clients', $id);

        return response()->json(['added' => $added, 'message' => $added === 1 ? '1 client added.' : number_format($added).' clients added.']);
    }

    /** Throws a waiting sheet away. A sheet that was already added stays as a record of what came in. */
    public function decline(Request $request, int $id): JsonResponse
    {
        $this->authorizeImport($request);
        $import = DB::table('client_imports')->find($id);
        abort_unless($import, 404);
        abort_unless($import->status === 'waiting', 422, 'This sheet has already been added.');
        DB::table('client_import_rows')->where('client_import_id', $id)->delete();
        DB::table('client_imports')->where('id', $id)->delete();
        $this->access->audit($request->user(), 'declined import', 'clients', $id);

        return response()->json(['message' => 'Sheet discarded. No client was added.']);
    }

    private function authorizeImport(Request $request): void
    {
        $this->access->authorize($request->user(), 'clients', 'create');
    }

    /** @return array<string, mixed> */
    private function summary(object $import): array
    {
        $counts = DB::table('client_import_rows')->where('client_import_id', $import->id)->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total', 'state');

        return [
            'id' => $import->id, 'file_name' => $import->file_name, 'status' => $import->status, 'added' => $import->added, 'created_at' => $import->created_at,
            'new' => (int) ($counts['new'] ?? 0), 'duplicate' => (int) ($counts['duplicate'] ?? 0), 'problem' => (int) ($counts['problem'] ?? 0),
            'total' => (int) $counts->sum(),
        ];
    }
}
