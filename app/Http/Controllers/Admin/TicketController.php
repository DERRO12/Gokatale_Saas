<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Support tickets raised by restaurants from the back office or the apps. */
class TicketController extends Controller
{
    public const STATUSES = ['open', 'pending', 'answered', 'closed'];

    public function index(Request $request): View
    {
        $status = (string) $request->query('status');
        $rows = SupportTicket::with('company:id,business_name')
            ->when($status !== '', fn ($q) => $q->where('status', $status), fn ($q) => $q->whereIn('status', ['open', 'pending', 'answered']))
            ->orderByRaw("FIELD(status,'open','pending','answered','closed')")->orderByDesc('last_reply_at')
            ->limit(100)->get();

        return view('admin.tickets.index', compact('rows', 'status'));
    }

    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['company:id,business_name,slug,owner_phone', 'messages.user:id,full_name']);

        return view('admin.tickets.show', ['t' => $ticket]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $d = $request->validate(['body' => ['nullable', 'string', 'max:5000'], 'status' => ['required', Rule::in(self::STATUSES)]]);
        $body = trim((string) ($d['body'] ?? ''));
        DB::transaction(function () use ($ticket, $body, $d, $request) {
            $now = now();
            if ($body !== '') {
                SupportMessage::forceCreate(['ticket_id' => $ticket->id, 'company_id' => $ticket->company_id,
                    'user_id' => $request->user()->id, 'is_staff' => 1, 'body' => $body, 'created_at' => $now]);
            }
            $ticket->forceFill(['status' => $d['status'], 'updated_at' => $now]
                + ($body !== '' ? ['last_reply_at' => $now, 'last_reply_by' => 'staff'] : []))->save();
        });

        return back()->with('ok', 'Ticket updated.');
    }
}
