<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Update messages shown inside every restaurant's back office and apps. */
class AnnouncementController extends Controller
{
    public function index(): View
    {
        return view('admin.announcements', ['rows' => Announcement::orderByDesc('id')->limit(50)->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['nullable', 'string', 'max:5000'],
            'level' => ['required', Rule::in(['info', 'warning', 'success'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);
        Announcement::forceCreate($d + ['body' => '', 'is_active' => 1, 'created_at' => now()]);

        return back()->with('ok', 'Announcement published.');
    }

    public function hide(Announcement $announcement): RedirectResponse
    {
        $announcement->forceFill(['is_active' => 0])->save();

        return back()->with('ok', 'Announcement hidden.');
    }
}
