<?php

namespace Tests\Feature\Audit;

use OwenIt\Auditing\Contracts\Auditable;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * No code deletes or updates audited records in bulk, with one database statement.
 *
 * Why: the audit log only sees changes made through a model (load it, then save or delete it).
 * A statement such as Authorization::where(...)->delete() changes the rows directly and leaves no
 * trace, which is how the gaps fixed in #159 came about. This test reads the application's code
 * and fails if such a statement comes back. Models that aren't audited (such as skills and social
 * profiles) may still be changed in bulk. The development data tools in app/DevSeed are left out:
 * they write made-up history on purpose.
 *
 * If this fails: load the records and delete or save them one at a time, inside a transaction
 * (see GatekeepersController::revoke_all_auth).
 */
final class NoBulkWritesOnAuditedModelsTest extends TestCase
{
    public function test_no_code_writes_audited_records_in_bulk(): void
    {
        $audited = $this->auditedModels();
        $this->assertContains('Authorization', array_keys($audited), 'the audited models are being found');

        $files = 0;
        $found = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'DevSeed'.DIRECTORY_SEPARATOR)) {
                continue;
            }
            $files++;
            foreach ($this->statements(file_get_contents($file->getPathname())) as $statement) {
                if ($this->writesInBulk($statement, $audited)) {
                    $found[] = str_replace(app_path().DIRECTORY_SEPARATOR, 'app/', $file->getPathname()).': '.$statement;
                }
            }
        }

        $this->assertGreaterThan(50, $files, 'the app folder is being read');
        $this->assertSame([], $found, "These statements change audited records without the audit log seeing them:\n".implode("\n", $found));
    }

    /**
     * The checker itself: statements that must be caught, and ones that must not.
     */
    public function test_the_checker_tells_bulk_writes_from_single_ones(): void
    {
        $audited = $this->auditedModels();
        $caught = [
            "Authorization::where('gatekeeper_id', \$id)->delete()",
            "Authorization::query()->whereIn('id', \$ids)->update(['user_id' => 0])",
            "\$user->flags()->where('flag', \$flag)->delete()",
            '$role->permissions()->delete()',
            "DB::table('authorizations')->where('user_id', \$id)->delete()",
        ];
        $allowed = [
            "Authorization::where('gatekeeper_id', \$id)->get()->each->delete()",
            "\$user->flags()->where('flag', \$flag)->get()->each->delete()",
            '$gatekeeper->delete()',
            "\$user->update(['status' => 'active'])",
            "UserSkill::where('user_id', \$id)->delete()",
            "DB::table('audits')->where('id', \$id)->update(\$update)",
            "TeamAssignment::where(['user_id' => \$u, 'gatekeeper_id' => \$g])->firstOrFail()",
        ];
        foreach ($caught as $statement) {
            $this->assertTrue($this->writesInBulk($statement, $audited), "should be caught: $statement");
        }
        foreach ($allowed as $statement) {
            $this->assertFalse($this->writesInBulk($statement, $audited), "should be allowed: $statement");
        }
    }

    /** @return array<string, string> short class name => table, for every audited model */
    private function auditedModels(): array
    {
        $models = [];
        foreach (glob(app_path('Models/*.php')) as $path) {
            $class = 'App\\Models\\'.basename($path, '.php');
            if (class_exists($class) && is_subclass_of($class, Auditable::class)) {
                $models[class_basename($class)] = (new $class)->getTable();
            }
        }

        return $models;
    }

    /** The code's statements, without comments, each on one line. */
    private function statements(string $source): array
    {
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }

        return array_map(function ($chunk) {
            // keep only the last expression of the chunk (after the last { or })
            $chunk = preg_split('/[{}]/', $chunk);

            return trim(preg_replace('/\s+/', ' ', end($chunk)));
        }, explode(';', $code));
    }

    private function writesInBulk(string $statement, array $audited): bool
    {
        if (! preg_match('/->(delete|update|increment|decrement|forceDelete)\(/', $statement)) {
            return false;
        }
        // loads the records first, then writes them one at a time (or writes one loaded record)
        if (preg_match('/->(get|first|firstOrFail|find|findOrFail|sole|each)\b/', $statement)) {
            return false;
        }
        if (preg_match('/\b([A-Z]\w*)::(where\w*|query)\(/', $statement, $m)) {
            return array_key_exists($m[1], $audited);
        }
        if (preg_match("/DB::table\\(['\"](\\w+)['\"]\\)/", $statement, $m)) {
            return in_array($m[1], $audited, true);
        }

        // a relationship, such as $user->flags()->...->delete(): can't tell the model, so caught
        return (bool) preg_match('/\$\w+->\w+\(\)(->\w+\(.*\))?->(delete|update|increment|decrement|forceDelete)\(/', $statement);
    }
}
