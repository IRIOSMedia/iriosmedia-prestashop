<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Stock notices to the IRIOS Media sync service (DAT-7, DAT-8): when an order is placed, the products whose stock it
 * took are sent to POST https://<IRIOS Media domain>/v1/webhooks/prestashop/<Store ID>, so that a product that runs
 * out stops being advertised within seconds instead of at the next periodic read. Only the product ids travel
 * (PrestaShop product ids, not combinations): the service reads those products again.
 *
 * Nothing to configure. The notice is signed (X-Irios-Signature, HMAC-SHA256 of the body in base64) with a secret the
 * module generates (secret()), which the sync service reads in the sync API (/sync) with the key it already uses, so
 * it is never copied by hand. A short timeout, and a failure is only logged: the periodic read still catches the
 * change, and the order is never affected.
 */
class StockNotice
{
    const SIGNATURE_HEADER = 'X-Irios-Signature';

    /** Configuration key of the secret: global, the same for every shop */
    const SECRET_KEY = 'IRIOSMEDIA_SYNC_SECRET';

    const TIMEOUT_SECONDS = 2;

    const MAX_PRODUCTS = 100;

    const MIN_SECRET_LENGTH = 32;

    /** Where the notices of a shop go, or '' when IRIOS Media is not set up on it. */
    public static function url(Settings $settings): string
    {
        $view = $settings->view();

        return $view['configured'] ? 'https://' . $view['jsDomain'] . '/v1/webhooks/prestashop/' . $view['storeId'] : '';
    }

    /**
     * Product ids of order lines, without repeats, at most MAX_PRODUCTS.
     *
     * @param list<array<string, mixed>> $lines rows with product_id
     *
     * @return list<string>
     */
    public static function productIds(array $lines): array
    {
        $ids = [];
        foreach ($lines as $line) {
            $id = isset($line['product_id']) ? (int) $line['product_id'] : 0;
            if ($id > 0 && !in_array((string) $id, $ids, true)) {
                $ids[] = (string) $id;
            }
        }

        return array_slice($ids, 0, self::MAX_PRODUCTS);
    }

    public static function signature(string $body, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', $body, $secret, true));
    }

    /**
     * The secret, generated and kept the first time it is needed. Read from the database, not from the configuration
     * cache, so that two requests that generate it at the same time end up with the same one.
     */
    public static function secret(): string
    {
        $stored = self::readSecret();
        if ($stored !== '') {
            return $stored;
        }
        $db = \Db::getInstance();
        $exists = $db->getValue(
            'SELECT `id_configuration` FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = \'' . pSQL(self::SECRET_KEY) . '\''
            . ' AND `id_shop` IS NULL AND `id_shop_group` IS NULL'
        );
        if (!$exists) {
            \Configuration::updateGlobalValue(self::SECRET_KEY, bin2hex(random_bytes(24)));
        }
        $stored = self::readSecret();
        if ($stored === '') {
            throw new \RuntimeException('The IRIOS Media sync secret could not be kept');
        }

        return $stored;
    }

    /**
     * Sends the notice for an order's products. Never throws: returns whether the service accepted it.
     *
     * @param list<array<string, mixed>> $lines the order's lines (Order::getProducts())
     */
    public static function send(Settings $settings, array $lines, string $reference): bool
    {
        try {
            $target = self::url($settings);
            $ids = self::productIds($lines);
            if ($target === '' || $ids === []) {
                return false;
            }
            $body = Http\Json::encode(['product_ids' => $ids]);
            $curl = curl_init($target);
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
                CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    self::SIGNATURE_HEADER . ': ' . self::signature($body, self::secret()),
                ],
            ]);
            curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);
            if ($status >= 200 && $status < 300) {
                return true;
            }
            self::log(sprintf(
                'IRIOS Media: the stock notice for order %s was answered with %d%s',
                $reference,
                $status,
                $error !== '' ? ' (' . $error . ')' : ''
            ));
        } catch (\Throwable $e) {
            self::log(sprintf('IRIOS Media: the stock notice for order %s was not sent: %s', $reference, $e->getMessage()));
        }

        return false;
    }

    /**
     * What the sync API's /sync gives the service: where the notices go and the secret they are signed with.
     *
     * @return array{webhook_url: ?string, webhook_secret: ?string}
     */
    public static function sync(Settings $settings): array
    {
        $target = self::url($settings);

        return [
            'webhook_url' => $target !== '' ? $target : null,
            'webhook_secret' => $target !== '' ? self::secret() : null,
        ];
    }

    private static function readSecret(): string
    {
        $value = \Db::getInstance()->getValue(
            'SELECT `value` FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = \'' . pSQL(self::SECRET_KEY) . '\''
            . ' AND `id_shop` IS NULL AND `id_shop_group` IS NULL ORDER BY `id_configuration` ASC',
            false
        );

        return is_string($value) && strlen($value) >= self::MIN_SECRET_LENGTH ? $value : '';
    }

    private static function log(string $message): void
    {
        try {
            \PrestaShopLogger::addLog($message, 2, null, 'Module', null, true);
        } catch (\Throwable $e) {
            // never break the order
        }
    }
}
