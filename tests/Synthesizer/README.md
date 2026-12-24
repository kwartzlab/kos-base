# Synthesizer tests

Tests for the development data synthesizer: the `devseed:generate` simulation, the rollback, the
sliders, the visit goals and gatherings, and the "What can happen in a run" card (`app/DevSeed`,
`database/seeders/data/devseed-config.php`).

They are **not part of the default test run**: `vendor/bin/phpunit` and CI run only the Feature
and Unit suites, so changes elsewhere in kOS do not wait on them. Run them whenever you change the
synthesizer, its config or the base seed:

```sh
vendor/bin/phpunit --testsuite Synthesizer
```

To run one test, add a filter, for example:

```sh
vendor/bin/phpunit --testsuite Synthesizer --filter test_the_kiln_is_loaded_every_other_friday
```

They use the same in-memory SQLite database as the other tests (`phpunit.xml`). Never point them
at a development or production database: the rollback tests delete records.

The tests that keep the synthetic data tools away from production stay in the default run, because
they protect every deployment:

- `tests/Feature/DevSeed/SyntheticDataGuardTest.php`: the guard's checks
- `tests/Feature/Http/Controllers/SyntheticDataGenerateTest.php`: the Generate data page
- `tests/Feature/Http/Controllers/SyntheticDataRollbackTest.php`: the Roll back data page and command
