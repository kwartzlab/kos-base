<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\GoogleCalendar\Event;
use Tests\Fakes\Event as FakeEvent;
use Tests\TestCase;

final class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->active()->create();
    }

    public function test_it_loads_calendar_events_in_production_environment(): void
    {
        config(['app.env' => 'production']);
        $this->app->bind(Event::class, fn () => new FakeEvent);

        $this->followingRedirects()->actingAs($this->user)->get('/');

        $this->assertEquals(1, FakeEvent::$callCount);
    }

    public static function provideNonProductionEnvironments(): array
    {
        return [
            'testing' => ['environment' => 'testing'],
            'local' => ['environment' => 'local'],
            'dev' => ['environment' => 'dev'],
        ];
    }

    #[DataProvider('provideNonProductionEnvironments')]
    public function test_it_does_not_load_calendar_events_in_non_production_environment(string $environment): void
    {
        config(['app.env' => $environment]);
        $this->app->bind(Event::class, fn () => new FakeEvent);

        $this->actingAs($this->user)->get('/');

        $this->assertEquals(0, FakeEvent::$callCount);
    }

    /**
     * Google Calendar can't be read: Google is down, or the key file is missing or wrong.
     *
     * Why: the home page is the first page after logging in, and it used to fail for everyone.
     *
     * Expects: the home page opens without the events, and the reason is logged.
     */
    public function test_the_home_page_opens_when_the_calendar_cannot_be_read(): void
    {
        Exceptions::fake();
        // the menu on every page shows the date the member joined
        UserStatus::query()->create(['user_id' => $this->user->id, 'status' => 'active', 'updated_by' => 0, 'created_at' => now()->subYear()]);
        config(['app.env' => 'production']);
        $this->app->bind(Event::class, fn () => new class
        {
            public static function get(): never
            {
                throw new RuntimeException('Google is down');
            }
        });

        $this->followingRedirects()->actingAs($this->user)->get('/')->assertOk();

        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Google is down');
    }

    protected function tearDown(): void
    {
        FakeEvent::$callCount = 0;
        parent::tearDown();
    }
}
