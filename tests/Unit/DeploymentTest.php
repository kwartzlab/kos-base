<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Checks things a new or upgraded server needs from the repository itself, so that a launch does not
 * depend on someone remembering a setting or creating a folder by hand.
 */
final class DeploymentTest extends TestCase
{
    /**
     * Emails print the app's name in their header and footer. Laravel's default reads it from
     * APP_NAME in .env and falls back to "Laravel". Production's .env has never needed APP_NAME, and
     * adding it would rename the session cookie and sign members out, so kOS sets the name itself.
     *
     * Reads the file directly, because CI's .env does have an APP_NAME and would hide a missing name.
     *
     * Expects: config/app.php names the app KwartzlabOS.
     */
    public function test_the_app_name_does_not_depend_on_env(): void
    {
        $config = require config_path('app.php');

        $this->assertSame('KwartzlabOS', $config['name'] ?? null);
    }
}
