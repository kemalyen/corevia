<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class RecordAuditLog
{
    /** @var list<string> */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'token',
        'secret',
        'credential',
        'api_key',
        'apikey',
        'authorization',
        'cookie',
        'private_key',
        'passphrase',
    ];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function handle(
        string $event,
        ?int $actorId = null,
        string $actorType = 'system',
        ?int $accountId = null,
        ?Model $subject = null,
        ?string $subjectType = null,
        ?string $subjectId = null,
        array $metadata = [],
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        $resolvedSubjectType = $subject !== null ? $subject::class : $subjectType;
        $resolvedSubjectId = $subject !== null ? (string) $subject->getKey() : $subjectId;

        $inHttp = ! app()->runningInConsole();
        $resolvedIp = $ipAddress ?? ($inHttp ? request()->ip() : null);
        $resolvedUserAgent = $userAgent ?? ($inHttp ? request()->userAgent() : null);

        return AuditLog::query()->create([
            'event' => $event,
            'actor_id' => $actorId,
            'actor_type' => $actorType,
            'account_id' => $accountId,
            'subject_type' => $resolvedSubjectType,
            'subject_id' => $resolvedSubjectId,
            'metadata' => $this->redact($metadata),
            'ip_address' => $resolvedIp,
            'user_agent' => $resolvedUserAgent,
            'correlation_id' => $correlationId,
        ]);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function redact(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            $sanitized[$key] = is_array($value) ? $this->redact($value) : $value;
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = Str::lower($key);

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
