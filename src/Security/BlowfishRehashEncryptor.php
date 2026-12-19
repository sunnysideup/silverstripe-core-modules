<?php

declare(strict_types=1);

namespace Sunnysideup\CoreModules\Security;

use Psr\Log\LoggerInterface;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\DB;
use SilverStripe\Security\Member;
use SilverStripe\Security\PasswordEncryptor_Blowfish;

/**
 * The normal "blowfish" (bcrypt) encryptor, with two differences:
 *
 * 1. The cost is configurable ("blowfish_cost", default 12; core uses 10).
 *    Each +1 doubles the work needed to guess a password if the database is stolen.
 * 2. When someone logs in and their stored hash has a lower cost than the configured one,
 *    the hash is replaced by a new one at the configured cost. This is the only moment we
 *    have the plain-text password, so members who never log in again keep their old hash.
 *    (StalePasswordCleaner removes the passwords of members who have not logged in for a long time.)
 *
 * Registered for the "blowfish" algorithm in _config/stale-passwords.yml, so existing hashes keep working.
 */
class BlowfishRehashEncryptor extends PasswordEncryptor_Blowfish
{
    use Configurable;

    private static int $blowfish_cost = 12;

    /**
     * Set to false to stop upgrading old hashes on login.
     */
    private static bool $rehash_on_login = true;

    /**
     * PasswordEncryptor::create_for_algorithm() passes the values of the encryptor config as arguments.
     */
    public function __construct(mixed ...$ignored)
    {
        static::set_cost((int) static::config()->get('blowfish_cost'));
    }

    public function check($hash, $password, $salt = null, $member = null)
    {
        $valid = parent::check($hash, $password, $salt, $member);
        if ($valid && $member instanceof Member && $this->shouldRehash((string) $hash)) {
            $this->rehash($member, (string) $password);
        }

        return $valid;
    }

    private function shouldRehash(string $hash): bool
    {
        if (! static::config()->get('rehash_on_login')) {
            return false;
        }
        // "$2y$10$..." has the cost as two digits after the version.
        if (1 !== preg_match('/^\$2[axy]\$(\d{2})\$/', $hash, $matches)) {
            return false;
        }

        return (int) $matches[1] < static::get_cost();
    }

    /**
     * Writes straight to the database, on purpose: Member::write() would run the password rules
     * (an old password may not meet new rules), send the "your password changed" email and log the change.
     * The Member object in memory is left alone, so a later write() does not hash the hash again.
     * A failure here must never stop the login.
     */
    private function rehash(Member $member, string $password): void
    {
        if (! $member->exists() || '' === $password) {
            return;
        }
        try {
            $salt = $this->salt($password, $member);
            $hash = $this->encrypt($password, $salt, $member);
            DB::prepared_query(
                'UPDATE "Member" SET "Password" = ?, "Salt" = ? WHERE "ID" = ?',
                [$hash, $salt, (int) $member->ID]
            );
        } catch (\Throwable $throwable) {
            Injector::inst()->get(LoggerInterface::class)->warning(
                'Could not upgrade the password hash of member #' . (int) $member->ID . ': ' . $throwable->getMessage()
            );
        }
    }
}
