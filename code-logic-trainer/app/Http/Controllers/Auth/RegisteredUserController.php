<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\ClassroomEmailAssignment;
use App\Models\WhitelistedStudent;
use App\Models\User;
use App\Notifications\AccountPendingApproval;
use App\Services\AccountNotificationSender;
use App\Services\CodeLogicLoginAddress;
use App\Services\PlatformSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(PlatformSettingsService $settings): View
    {
        if (! $settings->get('registration_open', true)) {
            return view('auth.registration-closed');
        }

        return view('auth.register');
    }

    public function confirmation(Request $request): View|RedirectResponse
    {
        $loginAddress = $request->session()->pull('registration_login_address');

        if (! is_string($loginAddress) || $loginAddress === '') {
            return redirect()->route('login');
        }

        return view('auth.registration-confirmation', [
            'loginAddress' => $loginAddress,
        ]);
    }

    public function store(
        RegisterRequest $request,
        CodeLogicLoginAddress $loginAddress,
        AccountNotificationSender $notificationSender
    ): RedirectResponse
    {
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated, $loginAddress) {
            $personalEmail = strtolower(trim($validated['personal_email']));
            $whitelistEntry = WhitelistedStudent::whereRaw('LOWER(email) = ?', [$personalEmail])->first();
            $user = new User([
                'name' => $validated['name'],
                'email' => $loginAddress->generate($validated['name']),
                'personal_email' => $personalEmail,
                'year_level' => $validated['year_level'],
                'student_id' => $validated['student_id'],
                'password' => $validated['password'],
            ]);
            $user->forceFill([
                'role' => 'student',
                'account_status' => 'pending',
                'is_whitelisted' => $whitelistEntry !== null,
            ]);

            if ($whitelistEntry) {
                $user->createdBy()->associate($whitelistEntry->professor_id);
            }

            $user->save();

            $classAssignments = ClassroomEmailAssignment::query()
                ->whereRaw('LOWER(email) = ?', [$personalEmail])
                ->get(['id', 'classroom_id']);

            if ($classAssignments->isNotEmpty()) {
                $user->enrolledClassrooms()->syncWithoutDetaching($classAssignments->pluck('classroom_id')->all());
                ClassroomEmailAssignment::query()->whereIn('id', $classAssignments->modelKeys())->delete();
            }

            return $user;
        });

        $notificationSender->send($user, new AccountPendingApproval, 'registration confirmation');

        return redirect()
            ->route('register.confirmation')
            ->with('registration_login_address', $user->email);
    }
}
