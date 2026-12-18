<?php

namespace Tests\Feature\Http;

use Tests\TestCase;

/**
 * Laravel's health check at /up (bootstrap/app.php, withRouting health:).
 *
 * Why: it is the simple check after a deploy or the cutover, and for uptime monitoring: it answers
 * 200 when the app boots, without logging in and without showing any data.
 */
final class HealthCheckTest extends TestCase
{
    /**
     * Expects: 200 for a visitor who is not logged in, and a page that shows no member data.
     */
    public function test_up_answers_without_logging_in(): void
    {
        $this->get('/up')->assertOk()->assertSee('Application up');
    }
}
