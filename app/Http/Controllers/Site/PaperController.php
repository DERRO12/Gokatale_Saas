<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Paperwork;
use App\Support\Pdf;
use Illuminate\Support\Facades\DB;

/** Opens the PDF behind a private link (sent on WhatsApp). The signed route checks the link is genuine and not expired. */
class PaperController extends Controller
{
    public function show(string $type, int $id)
    {
        if ($type === 'doc') {
            $d = DB::table('gk_docs')->where('id', $id)->where('del_status', 'Live')->first();
            abort_unless($d, 404);
            [$bytes, $name] = Paperwork::docPdf($d);
        } elseif ($type === 'stay') {
            $b = DB::table('gk_bookings')->where('id', $id)->first();
            abort_unless($b, 404);
            [$bytes, $name] = Paperwork::stayPdf($b);
        } elseif ($type === 'due') {
            $p = DB::table('tbl_customer_due_receives')->where('id', $id)->where('del_status', 'Live')->first();
            abort_unless($p, 404);
            [$bytes, $name] = Paperwork::duePdf($p);
        } else {
            $s = DB::table('tbl_sales')->where('id', $id)->where('del_status', 'Live')->first();
            abort_unless($s, 404);
            [$bytes, $name] = Paperwork::salePdf($s);
        }

        return Pdf::response($bytes, $name);
    }
}
