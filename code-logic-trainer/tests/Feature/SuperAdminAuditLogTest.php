<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('super admins can filter audit events by action outcome and inclusive date range', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $actor = User::factory()->create(['role' => User::ROLE_PROFESSOR]);
    $target = User::factory()->create(['role' => User::ROLE_STUDENT]);
    $date = now()->startOfMonth()->addDays(4);

    $createEvent = function (string $action, string $outcome, $createdAt) use ($actor, $target): void {
        AuditLog::query()->create([
            'actor_id' => $actor->id,
            'target_type' => User::class,
            'target_id' => (string) $target->id,
            'action' => $action,
            'metadata' => ['before' => 'student', 'after' => 'professor'],
            'outcome' => $outcome,
            'created_at' => $createdAt,
        ]);
    };

    $createEvent('role.changed', 'success', $date);
    $createEvent('role.changed', 'denied', $date);
    $createEvent('setting.updated', 'success', $date);
    $createEvent('role.changed', 'success', $date->copy()->subMonth());
    $createEvent('role.changed', 'success', $date->copy()->addMonth());

    $this->actingAs($superAdmin)
        ->get(route('super-admin.audit-logs', [
            'action' => 'role.changed',
            'outcome' => 'success',
            'from' => $date->toDateString(),
            'to' => $date->toDateString(),
        ]))
        ->assertOk()
        ->assertSee('1 event')
        ->assertSee('Showing 1 of 1 events')
        ->assertSee('Clear filters')
        ->assertViewHas('logs', fn ($logs) => $logs->total() === 1
            && $logs->first()['action'] === 'role.changed'
            && $logs->first()['outcome'] === 'Success');
});

test('audit log distinguishes empty history from a filter with no matches', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.audit-logs'))
        ->assertOk()
        ->assertSee('No audit events have been recorded yet.');

    $this->get(route('super-admin.audit-logs', ['action' => 'role.changed']))
        ->assertOk()
        ->assertSee('No audit events match these filters.')
        ->assertSee('Adjust a filter or clear all filters')
        ->assertSee('Clear filters');
});

test('audit metadata is human readable and secrets stay redacted in details and raw payload', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $actor = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

    AuditLog::query()->create([
        'actor_id' => $actor->id,
        'action' => 'setting.updated',
        'metadata' => [
            'setting_key' => 'ai_groq_enabled',
            'before' => false,
            'after' => true,
            'api_key' => 'raw-api-secret-123',
            'reason' => 'Approved after review; password=raw-password-456; authorization: Bearer raw-auth-token-789',
            'context' => ['access_token' => 'nested-token-secret'],
        ],
        'ip_address' => '203.0.113.42',
        'outcome' => 'success',
    ]);

    AuditLog::query()->create([
        'actor_id' => $actor->id,
        'target_type' => User::class,
        'target_id' => '999',
        'action' => 'role.changed',
        'metadata' => [
            'before' => User::ROLE_STUDENT,
            'after' => User::ROLE_PROFESSOR,
            'reason' => 'Class access approved',
        ],
        'outcome' => 'success',
    ]);

    AuditLog::query()->create([
        'actor_id' => $actor->id,
        'action' => 'setting.updated',
        'metadata' => [
            'setting_key' => 'registration_open',
            'before' => true,
            'after' => true,
        ],
        'outcome' => 'success',
    ]);

    $response = $this->actingAs($superAdmin)->get(route('super-admin.audit-logs'));

    $response->assertOk()
        ->assertSee('Groq AI Enabled')
        ->assertSee('ai_groq_enabled')
        ->assertSee('Disabled')
        ->assertSee('Enabled')
        ->assertSee('Open Registration')
        ->assertSee('Student')
        ->assertSee('Professor')
        ->assertSee('No change')
        ->assertSee('Details')
        ->assertSee('Raw payload')
        ->assertSee('Reason')
        ->assertSee('IP address')
        ->assertSee('203.0.113.42')
        ->assertSee('api_key')
        ->assertSee('[redacted]')
        ->assertDontSee('raw-api-secret-123')
        ->assertDontSee('raw-password-456')
        ->assertDontSee('raw-auth-token-789')
        ->assertDontSee('nested-token-secret');

    expect(preg_match('/<details data-audit-raw[^>]*\bopen(?:\s|>)/', $response->getContent()))->toBe(0);
});

test('audit log load more returns the next filtered page and accurate visible count', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $date = now()->toDateString();

    foreach (range(1, 8) as $index) {
        AuditLog::query()->create([
            'actor_id' => $superAdmin->id,
            'action' => 'setting.updated',
            'metadata' => [
                'setting_key' => 'registration_open',
                'before' => false,
                'after' => true,
                'reason' => 'Setting event '.$index,
            ],
            'outcome' => 'success',
            'created_at' => now()->setTime(8, $index),
        ]);
    }

    $filters = [
        'action' => 'setting.updated',
        'outcome' => 'success',
        'from' => $date,
        'to' => $date,
    ];

    $this->actingAs($superAdmin)
        ->get(route('super-admin.audit-logs', $filters))
        ->assertOk()
        ->assertSee('Showing 6 of 8 events')
        ->assertSee('Load more events')
        ->assertSee('action=setting.updated', false)
        ->assertSee('outcome=success', false)
        ->assertSee('from='.$date, false)
        ->assertSee('to='.$date, false)
        ->assertViewHas('logs', fn ($logs) => $logs->total() === 8 && $logs->count() === 6);

    $response = $this->getJson(route('super-admin.audit-logs', [...$filters, 'page' => 2]));

    $response->assertOk()
        ->assertJsonPath('showing', 8)
        ->assertJsonPath('total', 8)
        ->assertJsonPath('nextPageUrl', null);

    expect($response->json('html'))->toContain('Setting event 1');
});
