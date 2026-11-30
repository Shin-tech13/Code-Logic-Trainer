<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    /**
     * Return metadata safe to render in the super-admin audit interface.
     *
     * @return array<string|int, mixed>
     */
    public function redactedMetadata(): array
    {
        return self::redactMetadata($this->metadata ?? []);
    }

    /**
     * @param  array<string|int, mixed>  $metadata
     * @return array<string|int, mixed>
     */
    private static function redactMetadata(array $metadata): array
    {
        $redacted = [];

        foreach ($metadata as $key => $value) {
            if (preg_match('/password|passwd|passphrase|token|secret|api[_-]?key|credential|hash|authorization|cookie|private[_-]?key|recovery[_-]?code/i', (string) $key) === 1) {
                $redacted[$key] = '[redacted]';

                continue;
            }

            $redacted[$key] = match (true) {
                is_array($value) => self::redactMetadata($value),
                is_string($value) => self::redactInlineSecrets($value),
                is_scalar($value), $value === null => $value,
                default => '[redacted]',
            };
        }

        return $redacted;
    }

    private static function redactInlineSecrets(string $value): string
    {
        $patterns = [
            '#\b(Bearer|Basic)\s+[A-Za-z0-9._~+/-]+=*#i',
            '~\b(password|passwd|passphrase|token|secret|api[_-]?key|credential|authorization|cookie|private[_-]?key|recovery[_-]?code)\s*[:=]\s*("[^"]*"|\'[^\']*\'|[^\s,;]+)~i',
        ];
        $replacements = [
            '$1 [redacted]',
            '$1=[redacted]',
        ];

        return preg_replace($patterns, $replacements, $value) ?? '[redacted]';
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
