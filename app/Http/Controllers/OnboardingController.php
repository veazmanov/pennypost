<?php

namespace App\Http\Controllers;

use App\Support\Username;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function editName(): View
    {
        return view('onboarding.name');
    }

    public function updateName(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $user->update([
            'name' => $validated['name'],
            'username' => $user->username ?? Username::from($validated['name']),
        ]);

        return redirect()->intended(route('correspondence.index', absolute: false));
    }
}
