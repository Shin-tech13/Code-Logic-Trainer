<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PlatformOverviewService
{
    private const SIGN_IN_ACTIONS = [
        'auth.sign_in.succeeded',
        'auth.sign_in.failed',
    ];

    public function __construct(private readonly SystemHealthCheckService $healthCheck) {}

    /** @return array<string, mixed> */
    public function data(): array
    {
        $health = $this->healthCheck->inspect();
        $databaseAvailable = $health['database']['status'] === 'ready';
        $checkedAt = $health['database']['checked_at'];

        $counts = [
            'active_accounts' => null,
            'admins' => null,
            'administrators' => null,
            'suspended_accounts' => null,
            'active_super_admins' => null,
        ];
        $roleBreakdown = collect();
        $signInChart = $this->emptySignInChart();
        $recentAuditActivity = collect();

        if ($databaseAvailable) {
            [$counts, $roleBreakdown] = $this->accountMetrics();
            $signInChart = $this->signInChart();
            $recentAuditActivity = $this->recentAuditActivity();
        }

        $healthyServices = 0;
        $monitoredServices = 0;
        $attentionServices = [];
        $serviceLabels = [
            'database' => 'Database',
            'cache' => 'Cache',
            'queue' => 'Queue',
            'mailer' => 'Mailer',
            'gemini' => 'Gemini',
            'groq' => 'Groq',
        ];

        foreach ($health as $service => $item) {
            if ($item['status'] !== 'disabled') {
                $monitoredServices++;
                if (in_array($item['status'], ['ready', 'configured'], true)) {
                    $healthyServices++;
                }
            }

            if (in_array($item['status'], ['missing', 'recent_failure', 'unavailable'], true)) {
                $attentionServices[] = [
                    'name' => $serviceLabels[$service] ?? Str::headline($service),
                    'detail' => $item['detail'],
                ];
            }
        }

        return [
            'health' => $health,
            'checkedAt' => $checkedAt,
            'databaseAvailable' => $databaseAvailable,
            'counts' => $counts,
            'roleBreakdown' => $roleBreakdown,
            'serviceHealth' => [
                'healthy' => $healthyServices,
                'monitored' => $monitoredServices,
                'percent' => $monitoredServices > 0
                    ? (int) round(($healthyServices / $monitoredServices) * 100)
                    : 0,
            ],
            'attentionServices' => $attentionServices,
            'signInChart' => $signInChart,
            'recentAuditActivity' => $recentAuditActivity,
        ];
    }

    /**
     * @return array{
     *     0: array{active_accounts: int, admins: int, administrators: int, suspended_accounts: int, active_super_admins: int},
     *     1: Collection<int, array{label: string, count: int}>
     * }
     */
    private function accountMetrics(): array
    {
        $roles = [
            User::ROLE_STUDENT => 'Students',
            User::ROLE_PROFESSOR => 'Professors',
            User::ROLE_ADMIN => 'Admins',
            User::ROLE_SUPER_ADMIN => 'Super admin',
        ];
        $roleCounts = array_fill_keys(array_keys($roles), 0);
        $activeAccounts = 0;
        $suspendedAccounts = 0;

        $groups = User::query()
            ->selectRaw('role, account_status, COUNT(*) as account_count')
            ->groupBy('role', 'account_status')
            ->get();

        foreach ($groups as $group) {
            $accountCount = (int) $group->account_count;

            if ($group->account_status === 'approved') {
                $activeAccounts += $accountCount;
                if (array_key_exists($group->role, $roleCounts)) {
                    $roleCounts[$group->role] = $accountCount;
                }
            }

            if ($group->account_status === 'suspended') {
                $suspendedAccounts += $accountCount;
            }
        }

        $admins = $roleCounts[User::ROLE_ADMIN];
        $activeSuperAdmins = $roleCounts[User::ROLE_SUPER_ADMIN];
        $roleBreakdown = collect($roles)
            ->map(fn (string $label, string $role): array => [
                'label' => $label,
                'count' => $roleCounts[$role],
            ])
            ->values();

        return [[
            'active_accounts' => $activeAccounts,
            'admins' => $admins,
            'administrators' => $admins + $activeSuperAdmins,
            'suspended_accounts' => $suspendedAccounts,
            'active_super_admins' => $activeSuperAdmins,
        ], $roleBreakdown];
    }

    /** @return array<string, mixed> */
    private function signInChart(): array
    {
        $today = today();
        $start = $today->copy()->subDays(13);
        $end = $today->copy()->addDay();
        $days = [];
        $dayIndexes = [];

        for ($offset = 0; $offset < 14; $offset++) {
            $date = $start->copy()->addDays($offset);
            $dayKey = $date->toDateString();
            $dayIndexes[$dayKey] = $offset;
            $days[] = [
                'date' => $dayKey,
                'label' => $date->format('n/j'),
                'successful' => 0,
                'failed' => 0,
            ];
        }

        $events = AuditLog::query()
            ->whereIn('action', self::SIGN_IN_ACTIONS)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->selectRaw('DATE(created_at) as activity_date, action, COUNT(*) as event_count')
            ->groupByRaw('DATE(created_at), action')
            ->get();

        foreach ($events as $event) {
            $index = $dayIndexes[$event->activity_date] ?? null;
            if ($index === null) {
                continue;
            }

            $series = $event->action === 'auth.sign_in.succeeded' ? 'successful' : 'failed';
            $days[$index][$series] = (int) $event->event_count;
        }

        return $this->chartGeometry($days);
    }

    /**
     * @param  list<array{date: string, label: string, successful: int, failed: int}>  $days
     * @return array<string, mixed>
     */
    private function chartGeometry(array $days): array
    {
        $left = 38;
        $right = 662;
        $top = 12;
        $bottom = 128;
        $maxValue = max(1, ...array_merge(
            array_column($days, 'successful'),
            array_column($days, 'failed'),
        ));
        $step = count($days) > 1 ? ($right - $left) / (count($days) - 1) : 0;
        $points = ['successful' => [], 'failed' => []];

        foreach ($days as $index => $day) {
            $x = $left + ($step * $index);
            foreach (array_keys($points) as $series) {
                $y = $bottom - (($day[$series] / $maxValue) * ($bottom - $top));
                $points[$series][] = number_format($x, 2, '.', '').','.number_format($y, 2, '.', '');
            }
        }

        $makeLine = static fn (array $seriesPoints): string => 'M '.implode(' L ', $seriesPoints);
        $makeArea = static function (array $seriesPoints) use ($left, $right, $bottom): string {
            return 'M '.$left.','.$bottom
                .' L '.implode(' L ', $seriesPoints)
                .' L '.$right.','.$bottom.' Z';
        };
        $tickValues = array_values(array_unique([0, (int) ceil($maxValue / 2), $maxValue]));
        $ticks = array_map(static function (int $value) use ($bottom, $top, $maxValue): array {
            $y = $bottom - (($value / $maxValue) * ($bottom - $top));

            return ['value' => $value, 'y' => number_format($y, 2, '.', '')];
        }, $tickValues);
        $hasData = collect($days)->contains(
            fn (array $day): bool => $day['successful'] > 0 || $day['failed'] > 0,
        );

        return [
            'days' => $days,
            'ticks' => $ticks,
            'successful_line' => $makeLine($points['successful']),
            'failed_line' => $makeLine($points['failed']),
            'successful_area' => $makeArea($points['successful']),
            'failed_area' => $makeArea($points['failed']),
            'has_data' => $hasData,
            'successful_total' => array_sum(array_column($days, 'successful')),
            'failed_total' => array_sum(array_column($days, 'failed')),
        ];
    }

    /** @return array<string, mixed> */
    private function emptySignInChart(): array
    {
        $days = [];
        for ($offset = 13; $offset >= 0; $offset--) {
            $date = today()->subDays($offset);
            $days[] = [
                'date' => $date->toDateString(),
                'label' => $date->format('n/j'),
                'successful' => 0,
                'failed' => 0,
            ];
        }

        return $this->chartGeometry($days);
    }

    /** @return Collection<int, array{id: int, label: string, actor: string, created_at: mixed, outcome: string}> */
    private function recentAuditActivity(): Collection
    {
        return AuditLog::query()
            ->with('actor:id,name,role')
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(fn (AuditLog $log): array => [
                'id' => $log->getKey(),
                'label' => $this->actionLabel($log->action),
                'actor' => $log->actor?->name ?? match ($log->action) {
                    'auth.sign_in.failed' => 'Identity not retained',
                    'recovery.executed' => 'CLI recovery',
                    default => 'System or removed account',
                },
                'created_at' => $log->created_at,
                'outcome' => $log->outcome,
            ]);
    }

    private function actionLabel(string $action): string
    {
        return match ($action) {
            'auth.sign_in.succeeded' => 'Successful sign-in',
            'auth.sign_in.failed' => 'Failed sign-in',
            'account.created', 'user.created' => 'Account created',
            'account.suspended' => 'Account suspended',
            'account.deleted' => 'Account deleted',
            'role.changed' => 'Role changed',
            'setting.updated' => 'Platform setting updated',
            'recovery.executed' => 'Recovery executed',
            'privilege.escalation.denied' => 'Access attempt denied',
            default => Str::headline(str_replace('.', ' ', $action)),
        };
    }
}
