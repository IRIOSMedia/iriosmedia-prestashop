<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * IRIOS Media uids of a shopper: CRM (customer id), EMAIL_SHA_256 (SHA-256 of the trimmed, lowercased email) and
 * PHONE_SHA_256 (SHA-256 of the phone in E.164), with the same normalization as every IRIOS Media integration, so that
 * the same email or phone gives the same hash everywhere. Pure, so it can be tested.
 */
class Identity
{
    const BROWSER_COOKIE = 'irs1P';

    const BROWSER_PREFIX = 'fc:';

    /** Keys of the uids in the sync API, by IRIOS Media namespace */
    const KEYS = ['CRM' => 'crm', 'EMAIL_SHA_256' => 'email_sha256', 'PHONE_SHA_256' => 'phone_sha256'];

    /**
     * The email is only hashed when it looks like one (it has an "@"): anything else would be a uid that matches no
     * shopper. A phone that is not in E.164 is left out: hashed wrong, it would be someone else's.
     *
     * @return list<array{namespace: string, uid: string}>
     */
    public static function uids(?int $customerId, ?string $email, ?string $phoneE164 = null): array
    {
        $uids = [];
        if ($customerId) {
            $uids[] = ['namespace' => 'CRM', 'uid' => (string) $customerId];
        }
        $email = mb_strtolower(trim((string) $email), 'UTF-8');
        if ($email !== '' && strpos($email, '@') !== false) {
            $uids[] = ['namespace' => 'EMAIL_SHA_256', 'uid' => hash('sha256', $email)];
        }
        if ($phoneE164 !== null && preg_match('/^\+[1-9][0-9]{7,14}$/', $phoneE164) === 1) {
            $uids[] = ['namespace' => 'PHONE_SHA_256', 'uid' => hash('sha256', $phoneE164)];
        }

        return $uids;
    }

    /**
     * uids as the sync API serves them: {crm?, email_sha256?, phone_sha256?, browser_id?}. The browser id is the UUID
     * of the irs1P cookie (browserUid), left out unless it is one.
     *
     * @param list<array{namespace: string, uid: string}> $uids
     * @param mixed $browserId
     *
     * @return array<string, string>
     */
    public static function keyed(array $uids, $browserId = null): array
    {
        $keyed = [];
        foreach ($uids as $uid) {
            if (isset(self::KEYS[$uid['namespace']])) {
                $keyed[self::KEYS[$uid['namespace']]] = $uid['uid'];
            }
        }
        if (is_string($browserId) && self::isUuid($browserId)) {
            $keyed['browser_id'] = $browserId;
        }

        return $keyed;
    }

    /**
     * Phone in E.164 with libphonenumber (the address's country, else the shop's); without that library, only a phone
     * already written in international format (+34…, 0034…). Null if it cannot be converted with certainty.
     *
     * The module ships libphonenumber in its vendor folder; it needs PHP 8, so on PHP 7 only the international format
     * is accepted.
     */
    public static function e164(?string $phone, ?string $country): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }
        if (PHP_VERSION_ID >= 80000 && class_exists('\libphonenumber\PhoneNumberUtil')) {
            try {
                $util = \libphonenumber\PhoneNumberUtil::getInstance();
                $number = $util->parse($phone, $country ? strtoupper($country) : null);

                return $util->isValidNumber($number)
                    ? $util->format($number, \libphonenumber\PhoneNumberFormat::E164)
                    : null;
            } catch (\Throwable $e) {
                return null;
            }
        }
        $compact = (string) preg_replace('/[^0-9+]/', '', $phone);
        $international = strpos($phone, '+') === 0 || strpos($compact, '00') === 0;
        $digits = (string) preg_replace('/^00/', '', (string) preg_replace('/[^0-9]/', '', $phone));

        return $international && preg_match('/^[1-9][0-9]{7,14}$/', $digits) === 1 ? '+' . $digits : null;
    }

    /**
     * Browser uuid from the irs1P cookie ("fc:<uuid>"), lowercased and without the prefix; null if missing or
     * tampered with.
     */
    public static function browserUid(?string $cookie): ?string
    {
        if ($cookie === null || strpos($cookie, self::BROWSER_PREFIX) !== 0) {
            return null;
        }
        $uuid = substr($cookie, strlen(self::BROWSER_PREFIX));

        return self::isUuid($uuid) ? strtolower($uuid) : null;
    }

    private static function isUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
