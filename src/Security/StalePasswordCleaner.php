<?php

declare(strict_types=1);

namespace Sunnysideup\CoreModules\Security;

use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\PermissionRoleCode;
use SilverStripe\Security\Security;

/**
 * Removes password hashes that we do not want in the database, so a stolen database has less to crack:
 *
 * 1. Weak hashes: anything that is not one of "allowed_algorithms" (e.g. sha1, md5, or a clear text password),
 *    including those in the password history (MemberPassword).
 * 2. Stale hashes: members who have not logged in for "inactive_after" (24 months), or CMS users who have not
 *    for "inactive_after_cms" (6 months). The login record is the LoginAttempt table (password and one-time-code
 *    logins), so keep its "Success" rows for longer than the longest period (see README).
 *
 * The member can still log in with a one-time code or "forgot password". Nothing else about the member changes.
 * Uses SQL, not Member::write(): no hooks run, no emails go out, nothing is sent to other systems.
 *
 * Safe to run any time, any number of times. It does nothing for a period until the LoginAttempt table
 * holds history for at least that long (so switching this on never clears everyone at once).
 *
 * Run it from a daily task, or from dev/build on sites without a cron job (StalePasswordsMemberExtension).
 */
class StalePasswordCleaner
{
    use Configurable;
    use Injectable;

    /**
     * Only log what would be cleared.
     */
    private static bool $dry_run = false;

    /**
     * Run from dev/build (StalePasswordsMemberExtension), but never on dev environments.
     * Set to false on sites that run this class from a daily task.
     */
    private static bool $run_on_dev_build = true;

    private static bool $clear_weak_algorithms = true;

    /**
     * Hashes of any other algorithm are weak.
     *
     * @var string[]
     */
    private static array $allowed_algorithms = ['blowfish'];

    private static bool $clear_inactive = true;

    /**
     * strtotime() strings. Passwords of members with no login since then are cleared.
     * A broken value never means "now" (that would clear everyone).
     */
    private static string $inactive_after = '-24 months';

    private static string $inactive_after_cms = '-6 months';

    /**
     * Permission codes that mean "CMS user", on top of every code that starts with CMS_ACCESS.
     * Child groups inherit the permissions of their parent groups.
     *
     * @var string[]
     */
    private static array $cms_permission_codes = ['ADMIN'];

    /**
     * Members per statement.
     */
    private static int $batch_size = 500;

    /**
     * @var string[]
     */
    private array $messages = [];

    /**
     * @var array<string, int>
     */
    private array $counts = ['weak' => 0, 'weak_cms' => 0, 'inactive' => 0, 'inactive_cms' => 0, 'history_rows' => 0];

    /**
     * @return array{messages: string[], counts: array<string, int>}
     */
    public function run(): array
    {
        $this->messages = [];
        $this->counts = array_fill_keys(array_keys($this->counts), 0);

        $cmsMemberIDs = $this->getCmsMemberIDs();
        if ($this->config()->get('clear_weak_algorithms')) {
            $this->clearWeakAlgorithms($cmsMemberIDs);
        }
        if ($this->config()->get('clear_inactive')) {
            $this->clearInactive($cmsMemberIDs);
        }

        return ['messages' => $this->messages, 'counts' => $this->counts];
    }

    /**
     * @param int[] $cmsMemberIDs
     */
    private function clearWeakAlgorithms(array $cmsMemberIDs): void
    {
        $allowed = array_values(array_filter(array_map('strval', (array) $this->config()->get('allowed_algorithms'))));
        if ([] === $allowed) {
            $this->messages[] = 'No allowed algorithms set, so every hash would count as weak. Nothing changed.';

            return;
        }
        $marks = DB::placeholders($allowed);

        $ids = array_map(
            'intval',
            DB::prepared_query(
                'SELECT "ID" FROM "Member" WHERE COALESCE("Password", \'\') <> \'\' AND COALESCE("PasswordEncryption", \'\') NOT IN (' . $marks . ')',
                $allowed
            )->column()
        );
        $this->counts['weak'] = count($ids);
        $this->counts['weak_cms'] = count(array_intersect($ids, $cmsMemberIDs));

        $historyCount = (int) DB::prepared_query(
            'SELECT COUNT(*) FROM "MemberPassword" WHERE COALESCE("PasswordEncryption", \'\') NOT IN (' . $marks . ')',
            $allowed
        )->value();
        $this->counts['history_rows'] = $historyCount;

        $this->messages[] = sprintf(
            'Weak password hashes: %d members (%d with CMS access), %d weak rows in the password history.',
            $this->counts['weak'],
            $this->counts['weak_cms'],
            $historyCount
        );
        if ($this->config()->get('dry_run')) {
            return;
        }
        $this->clearPasswords($ids, false);
        if ($historyCount > 0) {
            DB::prepared_query(
                'DELETE FROM "MemberPassword" WHERE COALESCE("PasswordEncryption", \'\') NOT IN (' . $marks . ')',
                $allowed
            );
        }
    }

    /**
     * @param int[] $cmsMemberIDs
     */
    private function clearInactive(array $cmsMemberIDs): void
    {
        if (! DB::get_schema()->hasTable('LoginAttempt')) {
            $this->messages[] = 'There is no LoginAttempt table. Inactive passwords not checked.';

            return;
        }
        if (! Security::config()->get('login_recording') && ! Member::config()->get('lock_out_after_incorrect_logins')) {
            $this->messages[] = 'Login attempts are not recorded (Security.login_recording is off). Inactive passwords not checked.';

            return;
        }
        $oldestAttempt = DB::query('SELECT MIN("Created") FROM "LoginAttempt"')->value();
        if (! $oldestAttempt) {
            $this->messages[] = 'The LoginAttempt table is empty. Inactive passwords not checked.';

            return;
        }

        $this->clearInactiveGroup(false, $cmsMemberIDs, (string) $oldestAttempt);
        $this->clearInactiveGroup(true, $cmsMemberIDs, (string) $oldestAttempt);
    }

    /**
     * @param int[] $cmsMemberIDs
     */
    private function clearInactiveGroup(bool $cms, array $cmsMemberIDs, string $oldestAttempt): void
    {
        $label = $cms ? 'CMS users' : 'Members';
        $rule = (string) $this->config()->get($cms ? 'inactive_after_cms' : 'inactive_after');
        $cutOff = $this->getCutOff($rule);
        if ($oldestAttempt > $cutOff) {
            $this->messages[] = sprintf(
                '%s: not checked yet, the login history only goes back to %s and the limit is %s ago.',
                $label,
                $oldestAttempt,
                ltrim($rule, '-')
            );

            return;
        }
        if ($cms && [] === $cmsMemberIDs) {
            return;
        }
        $ids = $this->findInactiveMemberIDs($cutOff, $cms, $cmsMemberIDs);
        $this->counts[$cms ? 'inactive_cms' : 'inactive'] = count($ids);
        $this->messages[] = sprintf('%s with a password and no login for %s: %d.', $label, ltrim($rule, '-'), count($ids));
        if (! $this->config()->get('dry_run')) {
            $this->clearPasswords($ids, true);
        }
    }

    /**
     * Last activity is the latest of: the newest successful login, the member being created,
     * and the newest password change (so a new password that was never used yet is not "stale").
     *
     * @param int[] $cmsMemberIDs
     *
     * @return int[]
     */
    private function findInactiveMemberIDs(string $cutOff, bool $cms, array $cmsMemberIDs): array
    {
        $params = ['Success', $cutOff, $cutOff, $cutOff];
        $sql = '
            SELECT "m"."ID"
            FROM "Member" "m"
                LEFT JOIN (
                    SELECT "MemberID", MAX("Created") AS "LastDate" FROM "LoginAttempt" WHERE "Status" = ? GROUP BY "MemberID"
                ) "la" ON "la"."MemberID" = "m"."ID"
                LEFT JOIN (
                    SELECT "MemberID", MAX("Created") AS "LastDate" FROM "MemberPassword" GROUP BY "MemberID"
                ) "mp" ON "mp"."MemberID" = "m"."ID"
            WHERE COALESCE("m"."Password", \'\') <> \'\'
                AND "m"."Created" < ?
                AND ("la"."LastDate" IS NULL OR "la"."LastDate" < ?)
                AND ("mp"."LastDate" IS NULL OR "mp"."LastDate" < ?)';

        if ($cms) {
            $sql .= ' AND "m"."ID" IN (' . implode(', ', array_map('intval', $cmsMemberIDs)) . ')';
        } elseif ([] !== $cmsMemberIDs) {
            $sql .= ' AND "m"."ID" NOT IN (' . implode(', ', array_map('intval', $cmsMemberIDs)) . ')';
        }
        // the default admin is configured in .env, not by a password in the database
        $defaultAdmin = (string) Environment::getEnv('SS_DEFAULT_ADMIN_USERNAME');
        if ('' !== $defaultAdmin) {
            $sql .= ' AND "m"."Email" <> ?';
            $params[] = $defaultAdmin;
        }

        return array_map('intval', DB::prepared_query($sql, $params)->column());
    }

    /**
     * @param int[] $ids
     */
    private function clearPasswords(array $ids, bool $deleteHistory): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        // an empty algorithm makes the login throw an error, so always keep a valid one
        $algorithm = (string) Security::config()->get('password_encryption_algorithm');
        foreach (array_chunk($ids, max(1, (int) $this->config()->get('batch_size'))) as $batch) {
            $in = implode(', ', $batch);
            DB::get_conn()->transactionStart();
            try {
                DB::prepared_query(
                    'UPDATE "Member" SET "Password" = NULL, "Salt" = NULL, "PasswordEncryption" = ?, "PasswordExpiry" = NULL WHERE "ID" IN (' . $in . ')',
                    [$algorithm]
                );
                if ($deleteHistory) {
                    DB::query('DELETE FROM "MemberPassword" WHERE "MemberID" IN (' . $in . ')');
                }
                DB::get_conn()->transactionEnd();
            } catch (\Throwable $throwable) {
                DB::get_conn()->transactionRollback();
                $this->messages[] = 'Could not clear a batch of passwords: ' . $throwable->getMessage();
            }
        }
    }

    /**
     * @return int[] members in a group (or child group) that gives CMS access
     */
    private function getCmsMemberIDs(): array
    {
        $groupIDs = $this->getCmsGroupIDs();
        if ([] === $groupIDs) {
            // Without CMS groups we can not tell who is staff: everyone is treated as a normal member (24 months).
            $this->messages[] = 'No groups with CMS access found.';

            return [];
        }

        return array_map(
            'intval',
            DB::query('SELECT DISTINCT "MemberID" FROM "Group_Members" WHERE "GroupID" IN (' . implode(', ', $groupIDs) . ')')->column()
        );
    }

    /**
     * @return int[]
     */
    private function getCmsGroupIDs(): array
    {
        $codes = array_values(array_filter(array_map('strval', (array) $this->config()->get('cms_permission_codes'))));

        $ids = Permission::get()
            ->filter(['Type' => Permission::GRANT_PERMISSION])
            ->filterAny(['Code:StartsWith' => 'CMS_ACCESS', 'Code' => $codes])
            ->columnUnique('GroupID');

        $roleIDs = PermissionRoleCode::get()
            ->filterAny(['Code:StartsWith' => 'CMS_ACCESS', 'Code' => $codes])
            ->columnUnique('RoleID');
        if ([] !== $roleIDs) {
            $ids = array_merge($ids, Group::get()->filter(['Roles.ID' => $roleIDs])->column('ID'));
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));

        $newIDs = $ids;
        while ([] !== $newIDs) {
            $newIDs = array_map('intval', Group::get()->filter(['ParentID' => $newIDs])->column('ID'));
            $newIDs = array_diff($newIDs, $ids);
            $ids = array_merge($ids, $newIDs);
        }

        return array_values(array_filter($ids));
    }

    /**
     * @return string date time, in the database format
     */
    private function getCutOff(string $rule): string
    {
        $now = DBDatetime::now()->getTimestamp();
        $timestamp = '' !== $rule ? strtotime($rule, $now) : false;
        // an empty, broken or future value must never mean "now": that would clear everyone.
        if (false === $timestamp || $timestamp >= $now) {
            $timestamp = strtotime('-10 years', $now);
        }

        return date('Y-m-d H:i:s', (int) $timestamp);
    }
}
