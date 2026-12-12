<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use Database\Factories\UserFactory;
use Faker\Factory as FakerFactory;

/**
 * Faker's unique() only covers one PHP process. The testing DB keeps rows
 * from earlier runs, so a plain safeEmail can match a leftover user and a
 * login test then authenticates the wrong person (flaky 400 in
 * AiAgentApiTest::testBotLogsInThroughNormalTokenFlow).
 */
class UserFactoryEmailUniquenessTest extends TestCase
{
    use DatabaseTransactions;

    public function testFactoryEmailDoesNotRepeatAcrossRuns()
    {
        // Two generators with the same seed stand in for two separate runs.
        $probe = new class extends UserFactory {
            public function emailWithSeed(int $seed): string
            {
                $this->faker = FakerFactory::create();
                $this->faker->seed($seed);
                return $this->definition()['email'];
            }
        };

        $this->assertNotSame($probe->emailWithSeed(1234), $probe->emailWithSeed(1234));
    }
}
