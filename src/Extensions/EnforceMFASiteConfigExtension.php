<?php

declare(strict_types=1);

namespace Sunnysideup\CoreModules\Extensions;

use SilverStripe\Control\Director;
use SilverStripe\Core\Extension;
use SilverStripe\ORM\DB;
use SilverStripe\SiteConfig\SiteConfig;

/**
 * On dev/build of test and live sites, if MFA is not required yet, makes it required
 * from a default date (an existing date is kept). If MFA is already required, nothing changes.
 * Dev sites are left alone. The Default Admin is handled separately
 * (see DefaultAdminEnforcementManager).
 *
 * Uses the settings of the MFA module: MFARequired and MFAGracePeriodExpires
 * ("MFA will be required from"). Before that date MFA setup is optional.
 */
class EnforceMFASiteConfigExtension extends Extension
{
    /**
     * Date (Y-m-d) from which MFA is required, if nothing has been set yet.
     */
    private static string $default_mfa_required_from = '2027-02-15';

    public function onRequireDefaultRecords()
    {
        if (! Director::isLive() && ! Director::isTest()) {
            return;
        }

        $date = trim((string) $this->getOwner()->config()->get('default_mfa_required_from'));
        if ($date === '') {
            return;
        }

        // On a brand new database the default record is only created after this hook runs.
        SiteConfig::current_site_config();

        foreach (SiteConfig::get() as $siteConfig) {
            // Already required: nothing to do.
            if ($siteConfig->MFARequired) {
                continue;
            }
            $siteConfig->MFARequired = true;
            // keep a date that someone has already chosen
            if (! $siteConfig->MFAGracePeriodExpires) {
                $siteConfig->MFAGracePeriodExpires = $date;
            }
            $siteConfig->write();
            DB::alteration_message('Set MFA to be required from ' . $date . ' on SiteConfig #' . $siteConfig->ID, 'changed');
        }
    }
}
