<?php

namespace App\Http\Controllers;

use App\Customers\CustomerFilter;
use App\Enums\AuditAction;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Tag;
use App\Oidc\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The project reference file (integration contract 1, "Project reference file"), which gives the names and ids of
 * customers to an app without a server, such as Mileage Tracker. The person chooses which customers go to the file, and
 * nothing else about them does.
 */
class ProjectReferenceController extends Controller
{
    public const FORMAT = 'business-suite/project-references';

    public const VERSION = 1;

    public const MAX_CUSTOMERS = 5000;

    public const MAX_BYTES = 2 * 1024 * 1024;

    /** Customers on the page to choose from. With more, the person narrows the search or takes them all. */
    public const SHOWN = 200;

    public function show(Request $request): View
    {
        $filter = CustomerFilter::of($request);

        return view('project-references', [
            'filter' => $filter,
            'total' => $filter->query()->count(),
            'customers' => $filter->query()->limit(self::SHOWN)->get(),
            'categories' => Category::query()->orderBy('name')->get(),
            'allTags' => Tag::query()->orderBy('name')->get(),
        ]);
    }

    public function download(Request $request): StreamedResponse|RedirectResponse
    {
        $query = CustomerFilter::of($request)->query();
        if (! $request->boolean('all')) {
            $ids = array_filter((array) $request->input('customers', []), fn (mixed $id) => is_string($id) && ctype_digit($id));
            $query->whereKey(array_map(intval(...), array_slice(array_values($ids), 0, self::SHOWN)));
        }
        $customers = $query->limit(self::MAX_CUSTOMERS + 1)->get(['customers.id', 'customers.name']);
        if ($customers->isEmpty()) {
            return back()->with('error', __('references.none_chosen'));
        }
        $content = json_encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'app' => Settings::clientId(),
            'exportedAt' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'customers' => $customers->map(fn ($c) => ['app' => Settings::clientId(), 'id' => $c->reference(), 'name' => $c->name])->all(),
            'projects' => [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if ($customers->count() > self::MAX_CUSTOMERS || strlen($content) > self::MAX_BYTES) {
            return back()->with('error', __('references.too_many', ['max' => self::MAX_CUSTOMERS]));
        }
        AuditEvent::record(AuditAction::ReferencesExported, $request->user(), count: $customers->count());

        return Response::streamDownload(function () use ($content) {
            echo $content;
        }, 'project-references-'.now()->format('Y-m-d').'.json', ['Content-Type' => 'application/json; charset=UTF-8']);
    }
}
