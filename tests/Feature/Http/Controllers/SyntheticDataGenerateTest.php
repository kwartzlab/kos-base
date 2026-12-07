<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesSyntheticDatabase;
use Tests\TestCase;

/**
 * The Generate data page (/dev/generate), added with the synthetic data tools in December 2026:
 * who can open it, where it refuses, and a run through it, on the real base seed. The run itself
 * (what gets written and how it is marked) is covered by GenerateRunTest.
 *
 * Why: the page writes years of made-up history into the database, so it must be reachable only
 * by developers, never in production, and never on a database that is not synthetic.
 */
final class SyntheticDataGenerateTest extends TestCase
{
    use RefreshDatabase;
    use UsesSyntheticDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useSyntheticDatabase();
    }

    /**
     * A developer (developer tools permission, not a superuser) opens the page and sees where the
     * next run starts and the sliders at their config values.
     *
     * Why: this is the page's whole purpose; on a fresh base seed the run starts on the start date.
     */
    public function test_a_developer_sees_the_window_and_the_sliders(): void
    {
        $this->actingAs($this->developer())->get('/dev/generate')
            ->assertOk()
            ->assertSee('Next run starts')
            ->assertSee('2018-01-01 00:00')
            ->assertSee('Applications per week')
            ->assertSee('Applicants who give pronouns')
            ->assertSee('What can happen in a run')
            ->assertSee('Not generated yet')
            ->assertDontSee('may not be written to');
    }

    /**
     * Without the developer tools permission the page is refused; a visitor is sent to log in.
     *
     * Why: only developers may write synthetic data.
     */
    public function test_others_are_refused(): void
    {
        $this->actingAs(User::query()->find(20))->get('/dev/generate')->assertForbidden();
        $this->actingAs(User::query()->find(20))->postJson('/dev/generate', ['span' => 'days', 'days' => 1])->assertForbidden();
    }

    /**
     * Expects: a visitor who is not logged in is sent to the login page.
     */
    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get('/dev/generate')->assertRedirect('/login');
    }

    /**
     * In production the page does not exist, even for a superuser.
     *
     * Why: outside tests the route is not even registered in production; the middleware's own
     * environment check is the next layer, and answers 404 the same way.
     */
    public function test_the_page_does_not_exist_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->actingAs(User::query()->find(8))->get('https://localhost/dev/generate')->assertNotFound();
    }

    /**
     * Without SYNTHETIC_DATA_TOOLS=true the page does not exist.
     *
     * Why: a server has to opt in on purpose.
     */
    public function test_the_page_does_not_exist_without_the_opt_in(): void
    {
        config(['synthetic.enabled' => false]);

        $this->actingAs($this->developer())->get('/dev/generate')->assertNotFound();
    }

    /**
     * On a database that is not synthetic the page explains why and a run is refused, writing
     * nothing.
     *
     * Why: the developer needs to know what to fix, and nothing may be written meanwhile.
     */
    public function test_a_database_that_is_not_synthetic_is_explained_and_refused(): void
    {
        $developer = $this->developer();
        DB::table('users')->where('id', 1)->update(['email' => 'someone@gmail.com']);

        $this->actingAs($developer)->get('/dev/generate')
            ->assertOk()
            ->assertSee('may not be written to')
            ->assertSee('base seed');
        $this->actingAs($developer)->postJson('/dev/generate', ['span' => 'days', 'days' => 1])
            ->assertForbidden()
            ->assertJsonPath('message', 'Refused: this database may not be written to.');
        $this->assertSame(0, DB::table('authentications')->count());
    }

    /**
     * A one-week run streams its log: a START line with the window and the sliders used, one line
     * per thing that happened, and a DONE line; the swipes are in the database. Unknown slider
     * names are dropped.
     *
     * Why: the streamed log is what the developer watches; the DONE line tells the page the run
     * finished rather than broke off.
     */
    public function test_a_run_streams_its_log(): void
    {
        $response = $this->actingAs($this->developer())->post('/dev/generate', [
            'span' => 'days', 'days' => 7, 'sliders' => ['visiting' => 0.8, 'speed' => 11],
        ]);

        $response->assertOk();
        $log = $response->streamedContent();
        $this->assertStringStartsWith('## START {"from":"2018-01-01 00:00","until":"2018-01-08 00:00","seed":20180101,"sliders":{"visiting":0.8}}', $log);
        $this->assertMatchesRegularExpression('/^2018-01-0\d \d\d:\d\d  /m', $log);
        $this->assertStringContainsString("\n## DONE {", $log);
        $this->assertGreaterThan(0, DB::table('authentications')->count());
    }

    /**
     * A run longer than the 14-day limit needs confirming: without it, nothing runs and the page
     * gets a warning; with it, the run goes ahead.
     *
     * Why: long runs from the page are easy to start by accident and fill the browser with log.
     */
    public function test_a_long_run_needs_confirming(): void
    {
        $developer = $this->developer();

        $this->actingAs($developer)->postJson('/dev/generate', ['span' => 'days', 'days' => 15])
            ->assertStatus(409)
            ->assertJsonPath('days', 15);
        $this->assertSame(0, DB::table('authentications')->count());

        $response = $this->actingAs($developer)->post('/dev/generate', ['span' => 'days', 'days' => 15, 'confirm_long' => true]);
        $this->assertStringContainsString("\n## DONE {", $response->streamedContent());
    }

    /**
     * A developer finds Generate data in the DEVELOPMENT menu.
     *
     * Why: the page is only useful if developers can find it.
     */
    public function test_the_menu_lists_the_page(): void
    {
        $this->actingAs($this->developer())->get('/')
            ->assertSee('Generate data')
            ->assertSee('/dev/generate');
    }

    // Founder 1, Hannah Brooks: the base seed's testing persona, a Developer and not a superuser.
    private function developer(): User
    {
        $hannah = User::query()->find(1);
        $this->assertTrue($hannah->is_allowed('dev', 'tools') && ! $hannah->is_superuser());

        return $hannah;
    }
}
