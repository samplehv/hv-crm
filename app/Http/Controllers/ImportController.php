<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Importer;
use App\Support\SheetReader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Excel / CSV import: upload -> preview (nothing saved) -> confirm. Route needs perm:import.data. */
class ImportController extends Controller
{
    public function index()
    {
        return view('import.index', ['columns' => Importer::COLUMNS]);
    }

    /** A blank template with the expected headers and one example row. */
    public function template()
    {
        $rows = [Importer::COLUMNS, ['Delhi Metro Rail Corp', 'client', 'New Delhi', 'A. Sharma', 'Executive Engineer', '9811234567', 'a.sharma@example.com', 'Depot VRF replacement', 'tender', '1.2 Cr', '15-01-2027', 'DMRC/2026/123', 'CPPP', 'VRF / VRV', '']];
        $csv = implode("\r\n", array_map(fn ($r) => implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', $c).'"', $r)), $rows))."\r\n";

        return response("\xEF\xBB\xBF".$csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="hv-crm-import-template.csv"']);
    }

    public function preview(Request $request)
    {
        $cfg = config('crm.import');
        $request->validate(['file' => ['required', 'file', 'max:'.$cfg['max_kb'], 'extensions:xlsx,csv', 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream,text/csv,text/plain,application/csv,application/vnd.ms-excel']],
            ['file.extensions' => 'Upload an .xlsx or .csv file (in Excel: File > Save As).']);
        $this->forget($request);
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('imports', Str::random(40).'.'.$ext, 'local');
        $request->session()->put('import_file', ['path' => $path, 'ext' => $ext, 'name' => Str::limit($file->getClientOriginalName(), 120)]);

        return $this->show($request, false);
    }

    public function commit(Request $request)
    {
        // One import per person at a time; a double-click gets a friendly message, never a second run.
        $lock = Cache::lock('import:'.$request->user()->id, 120);
        if (! $lock->get()) {
            return redirect()->route('import.index')->withErrors(['file' => 'An import is already running. Wait a moment and check the records.']);
        }
        try {
            return $this->show($request, true);
        } finally {
            $lock->release();
        }
    }

    public function cancel(Request $request)
    {
        $this->forget($request);

        return redirect()->route('import.index');
    }

    private function show(Request $request, bool $commit)
    {
        // On commit, take the staged file out of the session first so it can only ever run once.
        $f = $commit ? $request->session()->pull('import_file') : $request->session()->get('import_file');
        if (! $f || ! Storage::disk('local')->exists($f['path'])) {
            return redirect()->route('import.index')->withErrors(['file' => 'Upload the file again.']);
        }
        $drop = function () use ($request, $f) {
            $request->session()->forget('import_file');
            Storage::disk('local')->delete($f['path']);
        };
        try {
            $rows = SheetReader::read(Storage::disk('local')->path($f['path']), $f['ext'], config('crm.import.max_rows'));
        } catch (RuntimeException $e) {
            $drop();
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        if (! $rows || ! array_key_exists('client', reset($rows))) {
            $drop();
            throw ValidationException::withMessages(['file' => 'The first row must be the headers from the template, with a "Client" column.']);
        }

        if (! $commit) {
            $result = Importer::run($rows, $request->user(), false);

            return view('import.preview', ['result' => $result, 'name' => $f['name'], 'total' => count($rows)]);
        }

        try {
            $result = Importer::run($rows, $request->user(), true);
        } finally {
            $drop(); // deleted even if the run fails
        }
        Audit::log('import.completed', null, ['file_rows' => count($rows)] + $result['counts']);

        return redirect()->route('import.index')->with('status', 'Imported: '.$result['counts']['projects_new'].' projects, '
            .$result['counts']['clients_new'].' new clients, '.$result['counts']['contacts_new'].' new contacts. '.$result['counts']['errors'].' rows skipped with errors.');
    }

    private function forget(Request $request): void
    {
        $old = $request->session()->pull('import_file');
        if ($old) {
            Storage::disk('local')->delete($old['path']);
        }
    }
}
