<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Str;

class AuditLogPresenter
{
    /** @var array<string, string> */
    private const FIELD_LABELS = [
        'ai_gemini_enabled' => 'Gemini AI Enabled',
        'ai_groq_enabled' => 'Groq AI Enabled',
        'feature_cassie_enabled' => 'Cassie Assistant Enabled',
        'registration_open' => 'Open Registration',
        'student_email_domains' => 'Student Email Domains',
        'professor_email_domains' => 'Professor Email Domains',
        'role' => 'Role',
        'account_status' => 'Account Status',
    ];

    /**
     * @return array{
     *     id: int|string,
     *     timestamp: string,
     *     timestamp_iso: string,
     *     actor_name: string,
     *     actor_role: ?string,
     *     target: string,
     *     action: string,
     *     outcome: string,
     *     outcome_tone: string,
     *     field_title: string,
     *     field_key: ?string,
     *     has_transition: bool,
     *     before: ?string,
     *     after: ?string,
     *     no_change: bool,
     *     details: list<array{label: string, value: string}>,
     *     ip_address: ?string,
     *     raw_payload: string
     * }
     */
    public function present(AuditLog $log): array
    {
        $metadata = $log->redactedMetadata();
        $fieldKey = $this->fieldKey($log->action, $metadata);
        $hasTransition = array_key_exists('before', $metadata) && array_key_exists('after', $metadata);
        $before = $hasTransition ? $this->formatValue($metadata['before'], $fieldKey ?? '') : null;
        $after = $hasTransition ? $this->formatValue($metadata['after'], $fieldKey ?? '') : null;
        $outcomeTone = match ($log->outcome) {
            'success' => 'success',
            'denied' => 'failure',
            default => 'neutral',
        };
        $encodedMetadata = json_encode(
            $metadata,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        return [
            'id' => $log->getKey(),
            'timestamp' => $log->created_at?->format('Y-m-d H:i:s') ?? '—',
            'timestamp_iso' => $log->created_at?->toIso8601String() ?? '',
            'actor_name' => $log->actor?->name ?? match ($log->action) {
                'auth.sign_in.failed' => 'Identity not retained',
                'recovery.executed' => 'CLI recovery',
                default => 'System or removed account',
            },
            'actor_role' => $log->actor?->role,
            'target' => $this->targetLabel($log),
            'action' => $log->action,
            'outcome' => match ($log->outcome) {
                'success' => 'Success',
                'denied' => 'Failed',
                default => Str::headline($log->outcome),
            },
            'outcome_tone' => $outcomeTone,
            'field_title' => $this->fieldTitle($fieldKey),
            'field_key' => $fieldKey,
            'has_transition' => $hasTransition,
            'before' => $before,
            'after' => $after,
            'no_change' => $hasTransition && $metadata['before'] === $metadata['after'],
            'details' => $this->details($metadata, $fieldKey),
            'ip_address' => filter_var($log->ip_address, FILTER_VALIDATE_IP) ? $log->ip_address : null,
            'raw_payload' => $encodedMetadata === false ? '{}' : $encodedMetadata,
        ];
    }

    /**
     * @param  array<string|int, mixed>  $metadata
     */
    private function fieldKey(string $action, array $metadata): ?string
    {
        if (isset($metadata['setting_key']) && is_string($metadata['setting_key'])) {
            return $metadata['setting_key'];
        }

        return match ($action) {
            'role.changed', 'admin.created', 'super_admin.created' => 'role',
            'account.status.changed', 'account.suspended' => 'account_status',
            default => null,
        };
    }

    private function fieldTitle(?string $fieldKey): string
    {
        if ($fieldKey === null) {
            return 'Event details';
        }

        return self::FIELD_LABELS[$fieldKey] ?? Str::headline(str_replace('_', ' ', $fieldKey));
    }

    private function targetLabel(AuditLog $log): string
    {
        if ($log->target_type === null) {
            return 'Platform';
        }

        $label = class_basename($log->target_type);

        return $log->target_id === null ? $label : $label.' #'.$log->target_id;
    }

    /**
     * @param  array<string|int, mixed>  $metadata
     * @return list<array{label: string, value: string}>
     */
    private function details(array $metadata, ?string $fieldKey): array
    {
        $details = [];

        foreach ($metadata as $key => $value) {
            if ($key === 'setting_key') {
                continue;
            }

            $key = (string) $key;
            $label = match ($key) {
                'before' => 'Before',
                'after' => 'After',
                'reason' => 'Reason',
                'attempted_action' => 'Attempted action',
                'requested_role' => 'Requested role',
                'previous_role' => 'Previous role',
                default => Str::headline(str_replace(['.', '_'], ' ', $key)),
            };
            $formatKey = match ($key) {
                'before', 'after' => $fieldKey ?? $key,
                'previous_role', 'requested_role' => 'role',
                default => $key,
            };
            $details[] = [
                'label' => $label,
                'value' => $this->formatValue($value, $formatKey),
            ];
        }

        return $details;
    }

    private function formatValue(mixed $value, string $key): string
    {
        if (is_bool($value)) {
            return $value ? 'Enabled' : 'Disabled';
        }

        if ($value === null) {
            return 'None';
        }

        if (is_array($value)) {
            if ($value === []) {
                return 'Empty list';
            }

            if (array_is_list($value)) {
                return Str::limit(implode(', ', array_map(
                    fn (mixed $item): string => $this->formatValue($item, $key),
                    $value,
                )), 180);
            }

            $formatted = [];
            foreach ($value as $nestedKey => $nestedValue) {
                $formatted[] = Str::headline(str_replace(['.', '_'], ' ', (string) $nestedKey))
                    .': '.$this->formatValue($nestedValue, (string) $nestedKey);
            }

            return Str::limit(implode(', ', $formatted), 180);
        }

        if (! is_string($value) && ! is_numeric($value)) {
            return '[unavailable]';
        }

        $value = trim((string) $value);
        if ($value === '') {
            return 'Empty';
        }

        if ($key === 'role') {
            return Str::headline($value);
        }

        if ($key === 'account_status') {
            return $value === 'approved' ? 'Active' : Str::headline($value);
        }

        return Str::limit($value, 180);
    }
}
