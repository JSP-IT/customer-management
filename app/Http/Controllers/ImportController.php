<?php

namespace App\Http\Controllers;

use App\Directory\Directory;
use App\Import\CsvFile;
use App\Import\Details;
use App\Import\ExportFile;
use App\Import\Importer;
use App\Import\InvalidImport;
use App\Models\CustomerImport;
use App\Models\CustomerImportRow;
use App\Support\SuiteApps;
use App\Support\Text;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Bringing customers from a CSV file, from the export file of another app or from its directory: a preview, a choice for
 * each row, a confirmation, and a comparison afterwards. A person sees their own imports, an administrator everybody's.
 */
class ImportController extends Controller
{
    public const PER_PAGE = 50;

    /** Which rows the preview shows. */
    public const SHOW = ['all', 'new', 'similar', 'problems'];

    public function index(Request $request): View
    {
        CustomerImport::removeOld();

        return view('imports.index', [
            'imports' => CustomerImport::query()->visibleTo($request->user())->with('creator')->withCount('rows')->orderByDesc('id')->limit(50)->get(),
            'directory' => Directory::enabled(),
        ]);
    }

    public function csv(Request $request): RedirectResponse
    {
        $file = $this->upload($request, 'csv', CsvFile::MAX_BYTES);

        return $this->attempt('csv', function () use ($request, $file) {
            $content = CsvFile::text((string) $file->getContent());
            CsvFile::read($content);

            return $this->start($request, CustomerImport::CSV, null, self::fileName($file), CustomerImport::COLUMNS, $content);
        });
    }

    public function file(Request $request, Importer $importer): RedirectResponse
    {
        $file = $this->upload($request, 'export', ExportFile::MAX_BYTES);

        return $this->attempt('export', function () use ($request, $file, $importer) {
            $export = ExportFile::read((string) $file->getContent());
            $import = $this->start($request, CustomerImport::FILE, $export['app'], self::fileName($file), CustomerImport::PREVIEW);
            $importer->preview($import, $export['customers']);

            return $import;
        });
    }

    /** Searches the directories of the other apps. */
    public function directory(Request $request, Directory $directory): View
    {
        abort_unless(Directory::enabled(), 404);
        $q = Text::line($request->query('q'), Directory::MAX_QUERY);

        return view('imports.directory', ['q' => $q, 'searched' => $request->has('q'), 'results' => $request->has('q') ? $directory->search($request, $q, app()->getLocale()) : []]);
    }

    /** The chosen ones are asked again, so that their details come from the other app and not from the form. */
    public function choose(Request $request, Directory $directory, Importer $importer): RedirectResponse
    {
        abort_unless(Directory::enabled(), 404);
        $data = $request->validate([
            'q' => ['present', 'nullable', 'string', 'max:'.Directory::MAX_QUERY],
            'app' => ['required', 'string', 'regex:/^[a-z0-9-]{1,40}$/'],
            'chosen' => ['required', 'array', 'max:'.Directory::LIMIT],
            'chosen.*' => ['string', 'max:80'],
        ], ['chosen.required' => __('imports.directory.none_chosen')]);
        $rows = [];
        foreach ($directory->search($request, (string) $data['q'], app()->getLocale()) as $result) {
            if ($result->app === $data['app']) {
                foreach ($data['chosen'] as $id) {
                    $entry = $result->find($id);
                    if ($entry !== null) {
                        $rows[] = $entry->details($result->app);
                    }
                }
            }
        }
        if ($rows === []) {
            return redirect()->route('imports.directory', ['q' => $data['q']])->with('error', __('imports.directory.gone'));
        }
        $title = trim((string) $data['q']) === '' ? __('imports.directory.all') : __('imports.directory.searched', ['q' => $data['q']]);
        $import = $this->start($request, CustomerImport::DIRECTORY, $data['app'], $title, CustomerImport::PREVIEW);
        $importer->preview($import, $rows);

        return redirect()->route('imports.show', $import);
    }

    public function show(Request $request, CustomerImport $import): View|RedirectResponse
    {
        $this->own($request, $import);

        return match ($import->status) {
            CustomerImport::COLUMNS => $this->columnsPage($import),
            CustomerImport::PREVIEW => $this->previewPage($request, $import),
            default => view('imports.result', [
                'import' => $import,
                'counts' => $this->outcomes($import),
                'rows' => $import->rows()->with(['customer.contacts', 'customer.category', 'customer.tags', 'match'])->paginate(self::PER_PAGE)->withQueryString(),
            ]),
        };
    }

    /** The field of each column of the CSV file. */
    public function columns(Request $request, CustomerImport $import, Importer $importer): RedirectResponse
    {
        $this->own($request, $import, CustomerImport::COLUMNS);
        $request->validate(['columns' => ['required', 'array', 'max:'.CsvFile::MAX_COLUMNS], 'columns.*' => ['nullable', Rule::in(array_keys(Details::FIELDS))]]);
        $mapping = array_filter((array) $request->input('columns'), fn (mixed $field) => is_string($field) && $field !== '');
        if (! in_array('name', $mapping, true)) {
            throw ValidationException::withMessages(['columns' => __('imports.columns.name_required')]);
        }
        if (count(array_unique($mapping)) !== count($mapping)) {
            throw ValidationException::withMessages(['columns' => __('imports.columns.twice')]);
        }

        return $this->attempt('columns', function () use ($import, $importer, $mapping) {
            $importer->preview($import, CsvFile::read((string) $import->content)->mapped(array_combine(array_map(intval(...), array_keys($mapping)), array_values($mapping))));

            return $import;
        });
    }

    /** The choices of the rows on one page of the preview. */
    public function rows(Request $request, CustomerImport $import): RedirectResponse
    {
        $this->own($request, $import, CustomerImport::PREVIEW);
        $request->validate(['actions' => ['array', 'max:'.self::PER_PAGE], 'actions.*' => [Rule::in([CustomerImportRow::CREATE, CustomerImportRow::COMPLETE, CustomerImportRow::SKIP])]]);
        $actions = (array) $request->input('actions', []);
        foreach ($import->rows()->whereKey(array_map(intval(...), array_keys($actions)))->get() as $row) {
            if (in_array($actions[$row->id], $row->choices(), true)) {
                $row->update(['action' => $actions[$row->id]]);
            }
        }
        if ($request->boolean('continue')) {
            return redirect()->route('imports.confirm', $import);
        }

        return redirect()->route('imports.show', [$import, ...$request->only(['show', 'page'])])->with('status', __('imports.preview.saved'));
    }

    public function confirm(Request $request, CustomerImport $import): View
    {
        $this->own($request, $import, CustomerImport::PREVIEW);
        $actions = $import->rows()->reorder()->toBase()->selectRaw('action, count(*) as n')->groupBy('action')->pluck('n', 'action');

        return view('imports.confirm', [
            'import' => $import,
            'create' => (int) $actions->get(CustomerImportRow::CREATE, 0),
            'complete' => (int) $actions->get(CustomerImportRow::COMPLETE, 0),
            'skip' => (int) $actions->get(CustomerImportRow::SKIP, 0),
            'similar' => $import->rows()->where('action', CustomerImportRow::CREATE)->where(fn (Builder $q) => $q->whereNotNull('match_id')->orWhereNotNull('same_as_row'))->count(),
        ]);
    }

    public function run(Request $request, CustomerImport $import, Importer $importer): RedirectResponse
    {
        $this->own($request, $import);
        set_time_limit(300);
        $done = $importer->run($import, $request->user());

        return redirect()->route('imports.show', $import)->with($done ? 'status' : 'error', __($done ? 'imports.done' : 'imports.already_done'));
    }

    /** Removes the import and its copy of the details. The customers that were brought stay. */
    public function destroy(Request $request, CustomerImport $import): RedirectResponse
    {
        $this->own($request, $import);
        $import->delete();

        return redirect()->route('imports.index')->with('status', __('imports.removed'));
    }

    private function columnsPage(CustomerImport $import): View
    {
        $csv = CsvFile::read((string) $import->content);

        return view('imports.columns', ['import' => $import, 'csv' => $csv, 'guess' => $csv->guess()]);
    }

    private function previewPage(Request $request, CustomerImport $import): View
    {
        $filters = [
            'all' => fn (Builder $q) => $q,
            'new' => fn (Builder $q) => $q->where('errors', '')->whereNull('match_id')->whereNull('same_as_row'),
            'similar' => fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNotNull('match_id')->orWhereNotNull('same_as_row')),
            'problems' => fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('errors', '<>', '')->orWhere('warnings', '<>', '')),
        ];
        $show = $request->query('show');
        $show = is_string($show) && isset($filters[$show]) ? $show : 'all';

        return view('imports.preview', [
            'import' => $import,
            'show' => $show,
            'counts' => array_map(fn (Closure $filter) => $filter($import->rows()->getQuery()->clone())->count(), $filters),
            'rows' => $filters[$show]($import->rows()->getQuery())->with('match')->paginate(self::PER_PAGE)->withQueryString(),
        ]);
    }

    /** @return array<string, int> */
    private function outcomes(CustomerImport $import): array
    {
        $outcomes = $import->rows()->reorder()->toBase()->selectRaw('outcome, count(*) as n')->groupBy('outcome')->pluck('n', 'outcome');
        $failed = $import->rows()->where('errors', '<>', '')->count();

        return [
            'total' => (int) $outcomes->sum(),
            'created' => (int) $outcomes->get(CustomerImportRow::CREATED, 0),
            'completed' => (int) $outcomes->get(CustomerImportRow::COMPLETED, 0),
            'skipped' => (int) $outcomes->get(CustomerImportRow::SKIPPED, 0) - $failed,
            'failed' => $failed,
        ];
    }

    private function own(Request $request, CustomerImport $import, ?string $status = null): void
    {
        abort_unless($import->created_by === $request->user()->id || $request->user()->isAdmin(), 404);
        abort_if($status !== null && $import->status !== $status, 404);
    }

    private function start(Request $request, string $kind, ?string $app, string $title, string $status, ?string $content = null): CustomerImport
    {
        return CustomerImport::query()->create([
            'kind' => $kind, 'app' => $app, 'title' => mb_substr($title, 0, 200), 'status' => $status, 'content' => $content, 'created_by' => $request->user()->id,
        ]);
    }

    private function upload(Request $request, string $field, int $bytes): UploadedFile
    {
        $request->validate([$field => ['required', 'file', 'max:'.intdiv($bytes, 1024)]], [
            $field.'.required' => __('imports.errors.no_file'),
            $field.'.uploaded' => __('imports.errors.size', ['max' => intdiv($bytes, 1024 * 1024)]),
            $field.'.max' => __('imports.errors.size', ['max' => intdiv($bytes, 1024 * 1024)]),
        ]);
        $file = $request->file($field);
        abort_unless($file instanceof UploadedFile, 400);

        return $file;
    }

    private static function fileName(UploadedFile $file): string
    {
        $name = Text::line(Str::limit($file->getClientOriginalName(), 150), 200);

        return $name === '' ? __('imports.csv_file') : $name;
    }

    /** @param Closure(): CustomerImport $start Refused files are told beside the field. */
    private function attempt(string $field, Closure $start): RedirectResponse
    {
        try {
            return redirect()->route('imports.show', $start());
        } catch (InvalidImport $e) {
            throw ValidationException::withMessages([$field => $e->text()]);
        }
    }

    /** @return list<string> The names of the apps whose export file can be read. */
    public static function exportApps(): array
    {
        return array_map(fn (string $app) => SuiteApps::name($app), ['quotation-calculator', 'contract-reminder', 'timesheet']);
    }
}
