<?php

use App\Models\Account;
use App\Models\User;
use App\Modules\IdentityAccess\Actions\RecordAuditLog;
use App\Modules\IdentityAccess\Models\AuditLog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('records an audit log entry with redacted sensitive metadata', function (): void {
    $user = User::factory()->create();
    $account = Account::factory()->create();

    $log = app(RecordAuditLog::class)->handle(
        event: 'auth.test',
        actorId: $user->getKey(),
        actorType: 'user',
        accountId: $account->getKey(),
        subject: $account,
        metadata: [
            'password' => 'super-secret',
            'nested' => [
                'api_key' => 'sk-12345',
                'access_token' => 'tok-abc',
                'safe_field' => 'visible',
            ],
            'client_secret' => 'sec-999',
        ],
    );

    expect($log->exists)->toBeTrue()
        ->and($log->event)->toBe('auth.test')
        ->and($log->actor_id)->toBe($user->getKey())
        ->and($log->account_id)->toBe($account->getKey())
        ->and($log->metadata)->toBe([
            'password' => '[REDACTED]',
            'nested' => [
                'api_key' => '[REDACTED]',
                'access_token' => '[REDACTED]',
                'safe_field' => 'visible',
            ],
            'client_secret' => '[REDACTED]',
        ]);
});

it('prevents updating or deleting existing audit log records', function (): void {
    $log = app(RecordAuditLog::class)->handle(event: 'immutable.test');

    expect(fn () => $log->update(['event' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and(AuditLog::query()->whereKey($log->getKey())->exists())->toBeTrue();
});

it('restricts AuditLogResource to super-admin and blocks mutations', function (): void {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    $masterData = User::factory()->create();
    $masterData->assignRole('master-data');

    $log = app(RecordAuditLog::class)->handle(event: 'access.test');

    expect(Gate::forUser($superAdmin)->allows('viewAny', AuditLog::class))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('view', $log))->toBeTrue()
        ->and(Gate::forUser($masterData)->allows('viewAny', AuditLog::class))->toBeFalse()
        ->and(Gate::forUser($masterData)->allows('view', $log))->toBeFalse()
        ->and(Gate::forUser($masterData)->allows('create', AuditLog::class))->toBeFalse()
        ->and(Gate::forUser($masterData)->allows('update', $log))->toBeFalse()
        ->and(Gate::forUser($masterData)->allows('delete', $log))->toBeFalse();

    $this->actingAs($superAdmin)
        ->get(route('filament.management.resources.audit-logs.index'))
        ->assertOk();

    $this->actingAs($superAdmin)
        ->get(route('filament.management.resources.audit-logs.view', $log))
        ->assertOk();

    $this->actingAs($masterData)
        ->get(route('filament.management.resources.audit-logs.index'))
        ->assertForbidden();
});

it('automatically records audit logs when accounts or users are updated', function (): void {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');
    $this->actingAs($superAdmin);

    $account = Account::factory()->create(['name' => 'Before Name']);
    $account->update(['name' => 'After Name']);

    $user = User::factory()->create(['account_id' => $account->getKey()]);
    $user->update(['name' => 'Updated User', 'password' => 'new-secret-password']);

    $accountLog = AuditLog::query()
        ->where('event', 'account.updated')
        ->where('subject_id', (string) $account->getKey())
        ->first();

    $userLog = AuditLog::query()
        ->where('event', 'user.updated')
        ->where('subject_id', (string) $user->getKey())
        ->first();

    expect($accountLog)->not->toBeNull()
        ->and($accountLog->actor_id)->toBe($superAdmin->getKey())
        ->and($accountLog->account_id)->toBe($account->getKey())
        ->and($accountLog->metadata['changes']['name'] ?? null)->toBe('After Name')
        ->and($userLog)->not->toBeNull()
        ->and($userLog->metadata['changes']['name'] ?? null)->toBe('Updated User')
        ->and($userLog->metadata['changes']['password'] ?? null)->toBe('[REDACTED]');
});
