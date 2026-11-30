<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use LogicException;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_id',
        'target_type',
        'target_id',
        'action',
        'metadata',
        'ip_address',
        'user_agent',
        'outcome',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Audit log entries are immutable.'));
    }

    public static function record(
        string $action,
        ?Model $target = null,
        array $metadata = [],
        string $outcome = 'success',
        ?int $actorId = null,
    ): self {
        $request = app()->runningInConsole() ? null : request();

        return self::query()->create([
            'actor_id' => $actorId ?? auth()->id(),
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey() === null ? null : (string) $target->getKey(),
            'action' => $action,
            'metadata' => self::redactMetadata($metadata),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'outcome' => $outcome,
        ]);
    }

    private static function redactMetadata(array $metadata): array
    {
        $redacted = [];

        foreach ($metadata as $key => $value) {
            if (preg_match('/password|token|secret|api[_-]?key|credential|hash/i', (string) $key) === 1) {
                $redacted[$key] = '[redacted]';

                continue;
            }

            $redacted[$key] = is_array($value)
                ? self::redactMetadata($value)
                : Arr::wrap($value)[0] ?? null;
        }

        return $redacted;
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
