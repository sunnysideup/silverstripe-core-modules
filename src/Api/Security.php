<?php

declare(strict_types=1);

namespace Sunnysideup\CoreModules\Tasks;

use SilverStripe\Control\Director;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Flushable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\DB;
use SilverStripe\Security\DefaultAdminService;
use SilverStripe\Security\Member;
use Throwable;

class Security implements Flushable
{
    /**
     * Narrowest CIDR prefix accepted in SS_ALLOW_AS_DEV_SITE.
     * Stops a typo like "0.0.0.0/0" from opening dev mode to the world.
     */
    private const MIN_PREFIX_IPV4 = 16;
    private const MIN_PREFIX_IPV6 = 32;

    public static function flush(bool $force = false): void
    {
        if (! $force && ! Director::is_cli()) {
            return;
        }

        try {
            DB::alteration_message('Flushing old default admins', 'deleted');
            DB::alteration_message('If this causes errors, then do a dev/build from the front-end', 'deleted');
            static::clearDefaultAdmin();
        } catch (Throwable $exception) {
            // do nothing, just log it
            error_log('Error clearing default admin: ' . $exception->getMessage());
        }
    }

    protected static function clearDefaultAdmin(): void
    {
        $service = Injector::inst()->get(DefaultAdminService::class);
        $currentDefaultAdmin = $service->findOrCreateDefaultAdmin();
        $excludeId = $currentDefaultAdmin instanceof Member ? (int) $currentDefaultAdmin->ID : 0;

        Member::get()
            ->filter(['FirstName' => ['Default Admin', 'DefaultAdmin']])
            ->exclude(['ID' => $excludeId])
            ->each(fn (Member $member) => $member->delete());
    }

    /**
     * Guard: returns false when the site is in dev mode on a remote server
     * and the visitor is not in the dev allow-list. The caller must halt.
     *
     * Call from app/_config.php inside an `if (Director::isDev())` block.
     */
    public static function allow_dev(): bool
    {
        return self::is_local_environment() || self::is_client_allowed_in_dev();
    }

    /**
     * True if this is CLI, or the machine has explicitly declared itself a
     * local development machine with SS_IS_LOCAL_MACHINE=true in its .env.
     *
     * Nothing from the HTTP request (Host header, client IP) is used here,
     * and network heuristics are not trusted on their own: Docker, cloud VPCs
     * and reverse proxies make private/loopback addresses common in production.
     */
    public static function is_local_environment(): bool
    {
        if (Director::is_cli()) {
            return true;
        }

        if (filter_var(Environment::getEnv('SS_IS_LOCAL_MACHINE'), FILTER_VALIDATE_BOOL) !== true) {
            return false;
        }

        // Safety net: if a local .env is copied to a server with a public IP, refuse.
        $serverAddr = trim((string) ($_SERVER['SERVER_ADDR'] ?? ''));
        if (filter_var($serverAddr, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false) {
            return false;
        }

        return true;
    }

    /**
     * True if the requesting client's IP matches an entry in SS_ALLOW_AS_DEV_SITE.
     * Entries are comma-separated IPs or CIDR ranges, IPv4 or IPv6, e.g.
     * SS_ALLOW_AS_DEV_SITE="203.0.113.7,198.51.100.0/24,2001:db8:abcd::/48"
     */
    public static function is_client_allowed_in_dev(): bool
    {
        $client = self::to_binary_ip($_SERVER['REMOTE_ADDR'] ?? null);
        if ($client === null) {
            return false;
        }

        foreach (self::get_dev_allow_list() as $entry) {
            if (self::ip_matches($client, $entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Allow-list from SS_ALLOW_AS_DEV_SITE (CSV). Loopback is NOT added
     * automatically: behind a same-host reverse proxy (nginx -> Apache,
     * Varnish, etc.) every visitor arrives as 127.0.0.1.
     *
     * @return list<string>
     */
    private static function get_dev_allow_list(): array
    {
        $env = trim((string) Environment::getEnv('SS_ALLOW_AS_DEV_SITE'));
        if ($env === '') {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', $env)),
            fn (string $entry) => $entry !== ''
        ));
    }

    /**
     * Does a binary client IP match an allow-list entry ("ip" or "ip/prefix")?
     * Invalid or overly broad entries never match.
     */
    private static function ip_matches(string $clientBin, string $entry): bool
    {
        [$network, $prefix] = array_pad(explode('/', $entry, 2), 2, null);

        $networkBin = self::to_binary_ip($network);
        if ($networkBin === null || strlen($networkBin) !== strlen($clientBin)) {
            return false;
        }

        $isV4 = strlen($networkBin) === 4;
        $maxBits = $isV4 ? 32 : 128;

        if ($prefix === null) {
            $bits = $maxBits;
        } else {
            if (! ctype_digit($prefix)) {
                return false;
            }
            $bits = (int) $prefix;
            $minBits = $isV4 ? self::MIN_PREFIX_IPV4 : self::MIN_PREFIX_IPV6;
            if ($bits > $maxBits || $bits < $minBits) {
                error_log("SS_ALLOW_AS_DEV_SITE: ignoring entry '{$entry}' (prefix out of range)");
                return false;
            }
        }

        $fullBytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if (strncmp($clientBin, $networkBin, $fullBytes) !== 0) {
            return false;
        }

        if ($remainder === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($clientBin[$fullBytes]) & $mask) === (ord($networkBin[$fullBytes]) & $mask);
    }

    /**
     * Validate an IP and return it in packed binary form, so that different
     * spellings of the same address compare equal. IPv4-mapped IPv6
     * (::ffff:192.0.2.1) is reduced to plain IPv4. Returns null if invalid.
     */
    private static function to_binary_ip(mixed $ip): ?string
    {
        if (! is_string($ip)) {
            return null;
        }

        $ip = trim($ip);
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $bin = inet_pton($ip);
        if ($bin === false) {
            return null;
        }

        if (strlen($bin) === 16 && str_starts_with($bin, str_repeat("\0", 10) . "\xFF\xFF")) {
            $bin = substr($bin, 12);
        }

        return $bin;
    }
}
