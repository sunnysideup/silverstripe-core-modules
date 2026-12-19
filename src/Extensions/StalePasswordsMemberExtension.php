<?php

declare(strict_types=1);

namespace Sunnysideup\CoreModules\Extensions;

use SilverStripe\Control\Director;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\DataExtension;
use Sunnysideup\CoreModules\Security\StalePasswordCleaner;

/**
 * Runs StalePasswordCleaner on dev/build, for sites that have no daily task.
 * Skipped on dev environments, so a local copy of a database keeps the passwords developers use.
 */
class StalePasswordsMemberExtension extends DataExtension
{
    public function requireDefaultRecords()
    {
        if (Director::isDev() || ! StalePasswordCleaner::config()->get('run_on_dev_build')) {
            return;
        }
        $result = StalePasswordCleaner::create()->run();
        foreach ($result['messages'] as $message) {
            DB::alteration_message($message, 'changed');
        }
    }
}
