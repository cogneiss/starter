<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\JoinWaitlist;
use App\Http\Requests\JoinWaitlistRequest;
use App\Support\FormFriction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public waitlist form. The answer is the same whether the address was new,
 * already waiting or already decided, so the page never reveals who is on the
 * list.
 */
final readonly class WaitlistController
{
    public function create(Request $request, FormFriction $friction): Response
    {
        return Inertia::render('waitlist/create', [
            'status' => $request->session()->get('status'),
            'friction' => $friction->props(),
        ]);
    }

    public function store(JoinWaitlistRequest $request, JoinWaitlist $action): RedirectResponse
    {
        $name = $request->input('name');

        $action->handle($request->string('email')->value(), is_string($name) && $name !== '' ? $name : null);

        return back()->with('status', __('ui.waitlist.thanks'));
    }
}
