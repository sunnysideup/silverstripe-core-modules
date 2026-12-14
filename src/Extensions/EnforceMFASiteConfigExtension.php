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
     * When MFA becomes required if nothing has been set yet.
     * Anything strtotime() understands, relative to the time dev/build runs (e.g. '+2 months' or '2027-02-15').
     * Empty to switch this off.
     */
    private static string $default_mfa_required_from = '+2 months';

    public function onRequireDefaultRecords()
    {
        if (! Director::isLive() && ! Director::isTest()) {
            return;
        }

        $setting = trim((string) $this->getOwner()->config()->get('default_mfa_required_from'));
        $timestamp = $setting === '' ? false : strtotime($setting);
        if ($timestamp === false) {
            return;
        }
        $date = date('Y-m-d', $timestamp);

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
