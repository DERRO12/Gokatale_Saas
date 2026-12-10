<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\Messaging\PlatformMailer;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Help and support: a restaurant raises tickets and talks with platform support (Super admin, Support tickets). */
class SupportController extends Controller
{
    public const CATEGORIES = ['general' => 'General question', 'pos' => 'POS and sales', 'stock' => 'Menu and stock',
        'printing' => 'Printers and receipts', 'payments' => 'Mobile money and payments', 'billing' => 'My plan and billing',
        'apps' => 'Windows or Android app', 'bug' => 'Something is broken', 'feature' => 'Idea or request'];

    public function index(Tenant $tenant): View
    {
        $rows = SupportTicket::where('company_id', $tenant->company->id)
            ->orderByRaw("FIELD(status,'answered','open','pending','closed')")->orderByDesc('last_reply_at')->limit(100)->get();

        return view('restaurant.support.index', ['rows' => $rows, 'categories' => self::CATEGORIES,
            'whatsapp' => preg_replace('/\D/', '', (string) PlatformSetting::read('support_whatsapp')),
            'email' => PlatformSetting::read('support_email'), 'company' => $tenant->company->business_name]);
    }

    public function store(Request $request, Tenant $tenant, PlatformMailer $mailer): RedirectResponse
    {
        $d = $request->validate([
            'subject' => ['required', 'string', 'max:190'],
            'category' => ['required', Rule::in(array_keys(self::CATEGORIES))],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'message' => ['required', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf,txt,csv,xlsx,docx'],
        ]);
        $now = now();
        $ticket = DB::transaction(function () use ($d, $tenant, $now, $request) {
            $t = SupportTicket::forceCreate(['company_id' => $tenant->company->id, 'user_id' => $tenant->user->id,
                'subject' => $d['subject'], 'category' => $d['category'], 'priority' => $d['priority'], 'status' => 'open',
                'last_reply_at' => $now, 'last_reply_by' => 'client', 'created_at' => $now]);
            $this->addMessage($t, $tenant, $d['message'], $request);

            return $t;
        });
        $this->tellStaff($mailer, $ticket, $tenant, 'New ticket', $d['message']);

        return redirect()->route('support.show', $ticket)->with('ok', 'Ticket #'.$ticket->id.' sent. Our team will reply here, usually within a few hours.');
    }

    public function show(Tenant $tenant, int $ticket): View
    {
        $t = $this->find($tenant, $ticket)->load('messages.user:id,full_name');

        return view('restaurant.support.show', ['t' => $t, 'categories' => self::CATEGORIES]);
    }

    public function reply(Request $request, Tenant $tenant, PlatformMailer $mailer, int $ticket): RedirectResponse
    {
        $t = $this->find($tenant, $ticket);
        $d = $request->validate(['message' => ['required_without:close', 'nullable', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf,txt,csv,xlsx,docx']]);
        if ($request->boolean('close')) {
            $t->forceFill(['status' => 'closed', 'updated_at' => now()])->save();

            return back()->with('ok', 'Ticket closed. Thank you.');
        }
        $now = now();
        DB::transaction(function () use ($t, $tenant, $d, $request, $now) {
            $this->addMessage($t, $tenant, $d['message'], $request);
            $t->forceFill(['status' => 'open', 'last_reply_at' => $now, 'last_reply_by' => 'client', 'updated_at' => $now])->save();
        });
        $this->tellStaff($mailer, $t, $tenant, 'New reply', $d['message']);

        return back()->with('ok', 'Reply sent.');
    }

    private function find(Tenant $tenant, int $id): SupportTicket
    {
        return SupportTicket::where('company_id', $tenant->company->id)->findOrFail($id);
    }

    private function addMessage(SupportTicket $t, Tenant $tenant, string $body, Request $request): void
    {
        $file = $request->file('attachment');
        SupportMessage::forceCreate(['ticket_id' => $t->id, 'company_id' => $t->company_id, 'user_id' => $tenant->user->id,
            'is_staff' => 0, 'body' => $body, 'created_at' => now(),
            'attachment' => $file ? $file->store('support/'.$t->company_id, 'public') : null]);
    }

    /** Emails the support address when one is set and email is configured; never blocks the ticket. */
    private function tellStaff(PlatformMailer $mailer, SupportTicket $t, Tenant $tenant, string $what, string $body): void
    {
        $to = PlatformSetting::read('support_email');
        if (! $to || ! $mailer->configured()) {
            return;
        }
        try {
            $mailer->send($to, "$what #{$t->id}: {$t->subject}", $tenant->company->business_name.' ('.$tenant->user->full_name.") wrote:\n\n".$body
                ."\n\nOpen it: ".route('admin.tickets.show', $t));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
