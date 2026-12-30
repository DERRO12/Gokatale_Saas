<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Tutorials;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Lesson videos: a list, and one page per video so that Google can show each video in its results. */
class TutorialController extends Controller
{
    public function index(): View
    {
        return view('site.tutorials.index', ['lessons' => collect(Tutorials::live())]);
    }

    public function show(Request $request, string $slug): View
    {
        $lesson = Tutorials::bySlug($slug);
        abort_unless($lesson !== null, 404);
        $all = collect(Tutorials::live());

        return view('site.tutorials.show', [
            'lesson' => $lesson,
            // ?t=24 opens the video at that second: Google's "key moments" link here.
            'start' => min(max(0, $request->integer('t')), $lesson['seconds'] - 1),
            'next' => $all->first(fn ($l) => $l['n'] > $lesson['n']),
            'more' => $all->reject(fn ($l) => $l['n'] === $lesson['n'])->sortBy(fn ($l) => [$l['group'] === $lesson['group'] ? 0 : 1, abs($l['n'] - $lesson['n'])])->take(6),
        ]);
    }
}
