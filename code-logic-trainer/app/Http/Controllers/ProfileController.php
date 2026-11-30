<?php

namespace App\Http\Controllers;

use App\Exceptions\FinalSuperAdminException;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AuditLog;
use App\Services\SuperAdminGuardrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'classrooms' => $request->user()->enrolledClassrooms()->orderBy('title')->get(),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    public function destroy(Request $request, SuperAdminGuardrail $guardrail): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        try {
            DB::transaction(function () use ($user, $guardrail): void {
                if ($user->isSuperAdmin()) {
                    $guardrail->delete($user);
                } else {
                    $user->delete();
                }

                AuditLog::record('account.deleted', $user, [
                    'role' => $user->role,
                    'account_status' => $user->account_status,
                ], 'success', (int) $user->getKey());
            });
        } catch (FinalSuperAdminException $exception) {
            AuditLog::record('account.delete.denied', $user, [
                'reason' => 'final_active_super_admin',
            ], 'denied', (int) $user->getKey());

            throw ValidationException::withMessages([
                'password' => $exception->getMessage(),
            ])->errorBag('userDeletion');
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
