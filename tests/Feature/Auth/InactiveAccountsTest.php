<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;
use Datalogix\GuardianPrivacy\Events\AccountDeleting;
use Datalogix\GuardianPrivacy\Exceptions\PrivacyConfigurationException;
use Datalogix\GuardianPrivacy\Notifications\InactiveAccountNotification;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\InactiveAccounts;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesInactivityColumns;
use Datalogix\GuardianPrivacy\Tests\Concerns\RunsInactiveAccounts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesInactivityColumns::class, RunsInactiveAccounts::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->emailVerification(isRequired: false)
        ->authenticatedRoutes('dashboard', fn () => Route::get('dashboard', fn () => 'the dashboard'))
        ->plugin(PrivacyPlugin::make(inactiveAccounts: ['deleteAfterDays' => 365, 'warnBeforeDays' => 30]))]);
});

/**
 * Sent without rendering an e-mail, for a test warning many users.
 */
class SilentInactiveAccountNotification extends InactiveAccountNotification
{
    public function via(object $notifiable): array
    {
        return ['silent'];
    }
}

beforeEach(function () {
    config(['mail.default' => 'array']);
});

test('a request counts as using the account', function () {
    $user = $this->inactiveFor(100, ['inactivity_warned_at' => now()]);
    $this->actingAs($user);

    $this->get('/dashboard')->assertOk();

    expect(Date::parse($user->fresh()->last_active_at)->isToday())->toBeTrue();
    expect($user->fresh()->inactivity_warned_at)->toBeNull();
});

it('is counted at most once a day', function () {
    $since = now()->subHours(5)->startOfSecond();
    $user = $this->createUser(['last_active_at' => $since]);
    $this->actingAs($user);

    $this->get('/dashboard')->assertOk();

    expect(Date::parse($user->fresh()->last_active_at)->equalTo($since))->toBeTrue();
});

test('an account is warned the days before', function () {
    $user = $this->inactiveFor(336);
    $this->inactiveFor(300);

    $this->runInactiveAccounts();
    $this->runInactiveAccounts();

    expect($this->warnedEmails())->toBe([$user->email]);
    expect(Mail::mailer('array')->getSymfonyTransport()->messages()->first()->toString())->toContain('in 30 days', url('/login'));
    expect($user->fresh()->inactivity_warned_at)->not->toBeNull();
});

it('is deleted only once warned for the days', function () {
    $user = $this->inactiveFor(400);

    expect($this->runInactiveAccounts())->toBe(0);
    expect(User::find($user->getKey()))->not->toBeNull();

    $this->travel(30)->days();
    Event::fake([AccountEventRecorded::class]);

    expect($this->runInactiveAccounts())->toBe(1);
    expect(User::find($user->getKey()))->toBeNull();
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type === PrivacyAccountEvent::InactiveAccountDeleted);
    Event::assertNotDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type === PrivacyAccountEvent::AccountDeleted);
});

test('logging in after the warning keeps the account', function () {
    $user = $this->inactiveFor(340);
    $this->runInactiveAccounts();
    $this->travel(29)->days();

    $this->actingAs($user)->get('/dashboard');
    $this->travel(2)->days();

    expect($this->runInactiveAccounts())->toBe(0);
    expect(User::find($user->getKey()))->not->toBeNull();
});

test('an account without an e-mail is warned silently and deleted all the same', function () {
    $user = $this->inactiveFor(400, ['email' => '']);

    $this->runInactiveAccounts();
    $this->travel(30)->days();

    expect($this->warnedEmails())->toBe([]);
    expect($this->runInactiveAccounts())->toBe(1);
});

test('an account never used counts from its creation', function () {
    $old = $this->createUser(['last_active_at' => null, 'created_at' => now()->subDays(400)]);
    $new = $this->createUser(['last_active_at' => null]);

    $this->runInactiveAccounts();
    $this->travel(30)->days();

    expect($this->warnedEmails())->toBe([$old->email]);
    expect($this->runInactiveAccounts())->toBe(1);
    expect(User::find($old->getKey()))->toBeNull();
    expect(User::find($new->getKey()))->not->toBeNull();
});

test('the users the fortress does not let in are kept', function () {
    $user = $this->inactiveFor(400, ['can_access' => false]);

    $this->runInactiveAccounts();
    $this->travel(30)->days();

    expect($this->runInactiveAccounts())->toBe(0);
    expect(User::find($user->getKey()))->not->toBeNull();
    expect($this->warnedEmails())->toBe([]);
    $this->artisan('guardian:inactive-accounts')->expectsOutputToContain('0 account(s)')->assertSuccessful();
});

test('every account is warned and deleted beyond the first page', function () {
    Notification::extend('silent', fn () => new class
    {
        public function send(): bool
        {
            return true;
        }
    });
    $this->app->bind(InactiveAccountNotification::class, SilentInactiveAccountNotification::class);
    $rows = array_map(fn (int $i) => [
        'name' => "User {$i}",
        'email' => "user-{$i}@example.com",
        'password' => 'hash',
        'last_active_at' => now()->subDays(400),
        'created_at' => now()->subDays(400),
    ], range(1, 1100));

    foreach (array_chunk($rows, 100) as $chunk) {
        DB::table('users')->insert($chunk);
    }

    $this->runInactiveAccounts();
    expect(DB::table('users')->whereNull('inactivity_warned_at')->count())->toBe(0);
    $this->travel(30)->days();

    expect($this->runInactiveAccounts())->toBe(1100);
    expect(DB::table('users')->count())->toBe(0);
});

test('a request with another guard of the same model counts', function () {
    config(['auth.guards.other' => ['driver' => 'session', 'provider' => 'users']]);
    $user = $this->inactiveFor(100);

    $this->actingAs($user, 'other');

    expect(Date::parse($user->fresh()->last_active_at)->isToday())->toBeTrue();
});

test('a request with a token counts', function () {
    $user = $this->inactiveFor(100, ['inactivity_warned_at' => now()]);
    Auth::viaRequest('token-of-the-test', fn (Request $request) => $request->bearerToken() === 'secret' ? User::find($user->getKey()) : null);
    config(['auth.guards.api' => ['driver' => 'token-of-the-test', 'provider' => 'users']]);
    Route::middleware('auth:api')->get('/api/me', fn () => 'me');

    $this->getJson('/api/me', ['Authorization' => 'Bearer secret'])->assertOk();

    expect(Date::parse($user->fresh()->last_active_at)->isToday())->toBeTrue();
    expect($user->fresh()->inactivity_warned_at)->toBeNull();
});

test('a warning that fails is sent again and its days do not count', function () {
    $user = $this->inactiveFor(400);
    $isDown = true;
    Event::listen(NotificationSending::class, function () use (&$isDown) {
        throw_if($isDown, RuntimeException::class, 'The mail server is down.');
    });

    $this->runInactiveAccounts();
    expect($user->fresh()->inactivity_warned_at)->toBeNull();

    $isDown = false;
    $this->travel(31)->days();

    expect($this->runInactiveAccounts())->toBe(0);
    expect($this->warnedEmails())->toBe([$user->email]);
    $this->travel(30)->days();
    expect($this->runInactiveAccounts())->toBe(1);
});

test('a warning still in the queue does not count', function () {
    Queue::fake();
    $user = $this->inactiveFor(400);

    $this->runInactiveAccounts();
    $this->travel(31)->days();

    expect($this->runInactiveAccounts())->toBe(0);
    expect($user->fresh()->inactivity_warned_at)->toBeNull();
});

test('a warning sent to a user active since does not count', function () {
    $user = $this->inactiveFor(400);
    $warnedFor = $user->getRawOriginal('last_active_at');
    $this->actingAs($user);

    app(InactiveAccounts::class)->markWarned($user, $warnedFor);

    expect($user->fresh()->inactivity_warned_at)->toBeNull();
});

test('an account that cannot be deleted does not keep the others', function () {
    $warned = ['inactivity_warned_at' => now()->subDays(31)];
    $failing = [$this->inactiveFor(400, $warned)->getKey(), $this->inactiveFor(400, $warned)->getKey()];
    $other = $this->inactiveFor(400, $warned);
    Event::listen(AccountDeleting::class, fn (AccountDeleting $event) => throw_if(in_array($event->user->getKey(), $failing, true), RuntimeException::class, 'It has open orders.'));

    $this->artisan('guardian:prune')->expectsOutputToContain('It has open orders.')->assertFailed();

    expect(User::find($other->getKey()))->toBeNull();
    expect(User::whereKey($failing)->count())->toBe(2);
});

test('a request before the migration keeps nothing', function () {
    Schema::table('users', function (Blueprint $table) {
        $table->dropIndex(['last_active_at']);
        $table->dropColumn(['last_active_at', 'inactivity_warned_at', 'anonymized_at']);
    });
    $this->actingAs($this->createUser());

    $this->get('/dashboard')->assertOk();
});

test('the users already there count from the migration', function () {
    // Not down(): on SQLite, which keeps no comments, it leaves the columns behind.
    Schema::table('users', function (Blueprint $table) {
        $table->dropIndex(['last_active_at']);
        $table->dropColumn(['last_active_at', 'inactivity_warned_at', 'anonymized_at']);
    });
    $user = $this->createUser(['created_at' => now()->subYears(3)]);

    $this->runMigration(__DIR__.'/../../../database/migrations/2026_01_01_001001_add_inactivity_columns_to_users_table.php');

    expect(Date::parse(DB::table('users')->where('id', $user->getKey())->value('last_active_at'))->isToday())->toBeTrue();
});

test('the command lists what would be done', function () {
    $this->inactiveFor(336, ['email' => 'soon@example.com']);

    $this->artisan('guardian:inactive-accounts')
        ->expectsOutputToContain('soon@example.com')
        ->assertSuccessful();

    expect($this->warnedEmails())->toBe([]);
});

test('the warning must come before the deletion', function (int $warnBeforeDays) {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->id('default')->default()->product()->plugin(PrivacyPlugin::make(inactiveAccounts: ['deleteAfterDays' => 30, 'warnBeforeDays' => $warnBeforeDays])));

    expect(fn () => $registry->validate())->toThrow(PrivacyConfigurationException::class);
})->with([30, 0, -5]);

test('the warning tells the days left and where to log in', function () {
    $mail = (new InactiveAccountNotification(30, 'https://example.com/login'))->toMail($this->createUser());

    expect($mail->subject)->toBe('Your account will be deleted for inactivity');
    expect($mail->actionUrl)->toBe('https://example.com/login');
    expect((new InactiveAccountNotification(30, null))->toMail($this->createUser())->actionUrl)->toBeNull();
});

test('guardian prune warns and deletes them', function () {
    $this->inactiveFor(400, ['inactivity_warned_at' => now()->subDays(31)]);

    $this->artisan('guardian:prune')->expectsOutput('Pruned 1 inactive account(s).')->assertSuccessful();

    expect(DB::table('users')->count())->toBe(0);
});

test('the days given to guardian prune take the place of those of the fortress', function () {
    $this->inactiveFor(100, ['inactivity_warned_at' => now()->subDays(31)]);

    $this->artisan('guardian:prune')->expectsOutput('Pruned 0 inactive account(s).')->assertSuccessful();
    $this->artisan('guardian:prune', ['--days' => ['inactive-accounts=90']])->expectsOutput('Pruned 1 inactive account(s).')->assertSuccessful();

    expect(DB::table('users')->count())->toBe(0);
});

test('days given to guardian prune within the warning warn nobody', function () {
    $this->inactiveFor(1);

    $this->artisan('guardian:prune', ['--days' => ['inactive-accounts=30']])
        ->expectsOutputToContain('must be more than that')
        ->assertFailed();

    expect($this->warnedEmails())->toBe([]);
    expect(DB::table('users')->whereNotNull('inactivity_warned_at')->count())->toBe(0);
});
