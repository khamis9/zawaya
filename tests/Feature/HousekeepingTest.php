<?php

use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The scheduled entry running an Artisan command.
 */
function scheduled(string $command): Event
{
    return collect(app(Schedule::class)->events())
        ->sole(fn (Event $event): bool => str_contains((string) $event->command, $command));
}

function bellRow(User $user, int $daysOld, bool $read): string
{
    $id = (string) Str::uuid();
    $user->notifications()->create(['id' => $id, 'type' => 'test', 'data' => []]);
    DB::table('notifications')->where('id', $id)->update([
        'created_at' => now()->subDays($daysOld),
        'read_at' => $read ? now()->subDays($daysOld) : null,
    ]);

    return $id;
}

test('read notifications older than 90 days are deleted, nothing else', function () {
    $user = User::factory()->create();
    $oldRead = bellRow($user, 91, true);
    $recentRead = bellRow($user, 89, true);
    $oldUnread = bellRow($user, 400, false);

    $this->artisan('notifications:prune')->assertSuccessful();

    expect(DB::table('notifications')->pluck('id')->sort()->values()->all())
        ->toBe(collect([$recentRead, $oldUnread])->sort()->values()->all())
        ->and(DB::table('notifications')->where('id', $oldRead)->exists())->toBeFalse();
});

test('failed jobs older than 30 days are pruned by the scheduled command', function () {
    foreach ([31, 29] as $daysOld) {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Failed '.$daysOld.' days ago',
            'failed_at' => now()->subDays($daysOld),
        ]);
    }

    expect(scheduled('queue:prune-failed')->command)->toContain('--hours=720');

    $this->artisan('queue:prune-failed', ['--hours' => 720])->assertSuccessful();

    expect(DB::table('failed_jobs')->pluck('exception')->all())->toBe(['Failed 29 days ago']);
});

test('both run daily on Lebanon time', function (string $command, string $at) {
    $event = scheduled($command);

    expect($event->expression)->toBe($at)
        ->and($event->timezone)->toBe('Asia/Beirut');
})->with([
    ['notifications:prune', '0 3 * * *'],
    ['queue:prune-failed', '15 3 * * *'],
]);
