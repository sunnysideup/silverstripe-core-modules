<?php

declare(strict_types=1);

namespace Sunnysideup\CoreModules\Service;

use SilverStripe\Control\Director;
use SilverStripe\MFA\Service\EnforcementManager;
use SilverStripe\Security\DefaultAdminService;
use SilverStripe\Security\Member;

/**
 * On test and live sites the Default Admin must always use MFA,
 * whatever the SiteConfig MFA settings say (they apply to all other users).
 * Still respects the MFA module being disabled (e.g. BYPASS_MFA) and dev sites.
 */
class DefaultAdminEnforcementManager extends EnforcementManager
{
    public function canSkipMFA(Member $member): bool
    {
        if ($this->mustUseMFA($member)) {
            return false;
        }

        return parent::canSkipMFA($member);
    }

    public function shouldRedirectToMFA(Member $member): bool
    {
        if ($this->mustUseMFA($member)) {
            return true;
        }

        return parent::shouldRedirectToMFA($member);
    }

    protected function mustUseMFA(Member $member): bool
    {
        if (! Director::isLive() && ! Director::isTest()) {
            return false;
        }

        if (! $this->isEnabled()) {
            return false;
        }

        $identifier = (string) $member->getField(Member::config()->get('unique_identifier_field'));

        return DefaultAdminService::isDefaultAdmin($identifier);
    }
}
