<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BackupException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\BusinessBackup;
use App\Services\BusinessData;
use App\Services\BusinessEraser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Super admin > Businesses > one business > Backup and reset. */
class BusinessDataController extends Controller
{
    use ConfirmsBusiness;

    public function __construct(private BusinessBackup $backup, private BusinessData $data) {}

    public function show(Company $company): View
    {
        $this->live($company);

        return view('admin.restaurants.data', ['c' => $company, 'copies' => $this->backup->copies($company->id), 'keep' => BusinessBackup::KEEP_DAYS,
            'sales' => DB::table('tbl_sales')->where('company_id', $company->id)->where('del_status', 'Live')->count()]);
    }

    /** The backup of now, or one of the copies kept on the server. */
    public function download(Request $request, Company $company): StreamedResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $this->live($company);
        $this->password($request);
        $copy = $request->filled('copy') ? $this->backup->copyPath($company->id, (string) $request->input('copy')) : null;
        app(BusinessEraser::class)->event($company->id, 'backup_download', null, $request->user()->id);
        $headers = ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store', 'X-Accel-Buffering' => 'no'];
        if ($copy) {
            return response()->download($copy, $company->slug.'-'.basename($copy), $headers);
        }

        return response()->streamDownload(function () use ($company) {
            set_time_limit(0);
            $this->backup->write($company, function (string $s) {
                echo $s;
                flush();
            });
        }, $this->backup->fileName($company), $headers);
    }

    public function import(Request $request, Company $company): RedirectResponse
    {
        $this->live($company);
        $this->sure($request, $company);

        return $this->attempt(function () use ($request, $company) {
            $path = $request->filled('copy') ? $this->backup->copyPath($company->id, (string) $request->input('copy')) : $this->uploaded($request);
            $about = $this->backup->check($path);
            if ((int) $about['company_id'] !== (int) $company->id) {
                throw new BackupException("This is a backup of {$about['name']}, not of {$company->business_name}. Nothing was changed.");
            }
            $this->backup->restore($path, $request->user()->id);

            return redirect()->route('admin.restaurants.data.show', $company)->with('ok', "{$company->business_name} is back as it was on ".\Carbon\Carbon::parse($about['made_at'])->format('j M Y, H:i').'.');
        });
    }

    /** From the Deleted page: brings back a business that was already erased. */
    public function importErased(Request $request): RedirectResponse
    {
        $this->password($request);

        return $this->attempt(function () use ($request) {
            $path = $this->uploaded($request);
            $about = $this->backup->check($path);
            if (Company::whereKey($about['company_id'])->where('del_status', 'Live')->exists()) {
                throw new BackupException("{$about['name']} is not erased. Open it under Businesses and import the backup there.");
            }
            $c = $this->backup->restore($path, $request->user()->id);

            return redirect()->route('admin.restaurants.show', $c)->with('ok', "{$c->business_name} is back as it was on ".\Carbon\Carbon::parse($about['made_at'])->format('j M Y, H:i').'. Check its plan and end date.');
        });
    }

    public function resetSales(Request $request, Company $company): RedirectResponse
    {
        $this->live($company);
        $this->sure($request, $company);

        return $this->attempt(function () use ($request, $company) {
            $this->data->resetSales($company, $request->user()->id);

            return redirect()->route('admin.restaurants.data.show', $company)->with('ok', "The sales of {$company->business_name} start from zero. A copy from before is listed below.");
        });
    }

    public function empty(Request $request, Company $company): RedirectResponse
    {
        $this->live($company);
        $this->sure($request, $company);

        return $this->attempt(function () use ($request, $company) {
            $this->data->empty($company, $request->user()->id);

            return redirect()->route('admin.restaurants.data.show', $company)->with('ok', "{$company->business_name} is empty now. A copy from before is listed below.");
        });
    }

    private function uploaded(Request $request): string
    {
        $f = $request->file('file');
        if (! $f || ! $f->isValid()) {
            throw new BackupException('Choose the backup file, up to 100 MB. Nothing was changed.');
        }

        return $f->getRealPath();
    }

    private function attempt(callable $do): RedirectResponse
    {
        try {
            return $do();
        } catch (BackupException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function live(Company $company): void
    {
        abort_if($company->isPlatform(), 404);
        if ($company->del_status !== 'Live') {
            abort(redirect()->route('admin.restaurants.deleted'));
        }
    }
}
